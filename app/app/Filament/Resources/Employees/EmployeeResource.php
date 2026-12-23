<?php

namespace App\Filament\Resources\Employees;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\WorkPattern;
use App\Services\LeaveBalance;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * 社員マスタ（kvgw と同じ項目: 社員番号・氏名・かな・部署・役職・メール・入社日・退職日・在籍の状態・備考）＋勤務パターン。
 * 管理者が登録・直す。責任者は部署の人を見るだけ。社員は消さない（記録のある社員は削除できない。退職にする）。
 */
class EmployeeResource extends Resource
{
    protected static ?string $model = Employee::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?string $modelLabel = '社員';

    protected static ?string $pluralModelLabel = '社員マスタ';

    protected static ?string $navigationLabel = '社員マスタ';

    protected static string|\UnitEnum|null $navigationGroup = '設定';

    protected static ?int $navigationSort = 50;

    protected static ?string $slug = 'employees';

    public static function canAccess(): bool { return (bool) auth()->user()?->isChief(); }

    public static function canCreate(): bool { return ! config('kattend.demo') && (bool) auth()->user()?->isAdmin(); }

    public static function canEdit(Model $record): bool { return static::canCreate(); }

    public static function canDelete(Model $record): bool { return static::canCreate() && $record->recordCount() === 0; }

    public static function canDeleteAny(): bool { return false; }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['department', 'workPattern', 'user'])->whereIn('id', auth()->user()?->visibleEmployeeIds() ?? []);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('no')->label('社員番号')->required()->maxLength(20)->regex('/^[A-Za-z0-9\-_]{1,20}$/')->unique(ignoreRecord: true)
                ->validationMessages(['regex' => '社員番号は英数字・ハイフン20文字までです。']),
            TextInput::make('name')->label('氏名')->required()->maxLength(60),
            TextInput::make('kana')->label('かな')->maxLength(60),
            Select::make('department_id')->label('部署')->relationship('department', 'name')->required()->preload(),
            TextInput::make('title')->label('役職')->maxLength(40),
            TextInput::make('email')->label('メール')->email()->unique(ignoreRecord: true)
                ->helperText('Google Workspace／Microsoft 365 で入るときは、アカウントのメールと同じにします。'),
            DatePicker::make('joined_on')->label('入社日'),
            DatePicker::make('left_on')->label('退職日')->afterOrEqual('joined_on'),
            Select::make('status')->label('在籍の状態')->options(Employee::STATUSES)->default('active')->required()
                ->helperText('退職にすると、アカウントがあってもログインできません。'),
            Select::make('work_pattern_id')->label('勤務パターン')->options(fn () => WorkPattern::where('active', true)->get()->mapWithKeys(fn ($p) => [$p->id => $p->label()]))->columnSpan(2),
            Textarea::make('note')->label('備考')->rows(2)->maxLength(2000)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('no')->label('社員番号')->sortable()->searchable(),
                TextColumn::make('name')->label('氏名')->weight('bold')->searchable()->description(fn (Employee $e) => $e->title),
                TextColumn::make('department.name')->label('部署')->placeholder('—'),
                TextColumn::make('status')->label('在籍')->badge()->formatStateUsing(fn ($state) => Employee::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['active' => 'success', 'leave' => 'warning', 'retired' => 'gray'][$state] ?? 'gray'),
                TextColumn::make('workPattern.name')->label('勤務パターン')->placeholder('既定')->visibleFrom('md'),
                TextColumn::make('leave_left')->label('有給の残り')->state(fn (Employee $e) => LeaveBalance::summary($e)['remaining'].' 日')->alignEnd(),
                TextColumn::make('user.login_id')->label('アカウント')->placeholder('なし')->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')->label('在籍')->options(Employee::STATUSES),
                SelectFilter::make('department_id')->label('部署')->relationship('department', 'name'),
            ])
            ->defaultSort('no')
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListEmployees::route('/'), 'create' => Pages\CreateEmployee::route('/create'), 'edit' => Pages\EditEmployee::route('/{record}/edit')];
    }
}
