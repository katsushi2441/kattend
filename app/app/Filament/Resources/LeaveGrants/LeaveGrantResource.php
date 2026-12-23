<?php

namespace App\Filament\Resources\LeaveGrants;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveGrant;
use App\Services\LeaveBalance;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * 有給休暇の付与（管理者が入れる）。何日付与するかは会社が決める（このシステムは日数を自動で決めない）。
 * 付与は直さず消さない（間違えたら、マイナスの日数で付与し直す）。使った日数は承認された休暇の申請から数える。
 */
class LeaveGrantResource extends Resource
{
    protected static ?string $model = LeaveGrant::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSun;

    protected static ?string $modelLabel = '有給休暇の付与';

    protected static ?string $pluralModelLabel = '有給休暇の付与';

    protected static ?string $navigationLabel = '有給休暇';

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'leave-grants';

    public static function canCreate(): bool { return (bool) auth()->user()?->isAdmin(); }

    public static function canEdit(Model $record): bool { return false; }

    public static function canDelete(Model $record): bool { return false; }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('employee')->whereIn('employee_id', auth()->user()?->visibleEmployeeIds() ?? []);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Select::make('employee_id')->label('社員')->required()->searchable()
                ->options(fn () => Employee::where('status', '!=', 'retired')->orderBy('no')->get()->mapWithKeys(fn ($e) => [$e->id => $e->label()])),
            DatePicker::make('granted_on')->label('付与した日')->required()->default(fn () => today()->toDateString())->live()
                ->afterStateUpdated(fn ($state, $set) => $state ? $set('expires_on', \Illuminate\Support\Carbon::parse($state)->addYears(2)->subDay()->toDateString()) : null),
            DatePicker::make('expires_on')->label('使える期限')->required()->default(fn () => today()->addYears(2)->subDay()->toDateString())->afterOrEqual('granted_on')
                ->helperText('はじめは付与した日から2年（労働基準法第115条の時効）。会社の決まりに合わせて直します。'),
            TextInput::make('days')->label('日数')->numeric()->step(0.5)->required()->helperText('間違えたときは、マイナスの日数で入れ直します。'),
            TextInput::make('note')->label('メモ')->placeholder('2026年10月 定期付与')->columnSpan(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('employee.name')->label('社員')->searchable()->description(fn (LeaveGrant $g) => $g->employee?->no),
                TextColumn::make('granted_on')->label('付与した日')->date('Y-m-d')->sortable(),
                TextColumn::make('days')->label('日数')->alignEnd()->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state, 1), '0'), '.').' 日'),
                TextColumn::make('expires_on')->label('期限')->date('Y-m-d'),
                TextColumn::make('left')->label('この人の残り（今日）')->state(fn (LeaveGrant $g) => LeaveBalance::summary($g->employee)['remaining'].' 日'),
                TextColumn::make('note')->label('メモ')->placeholder('—')->visibleFrom('md'),
            ])
            ->defaultSort('granted_on', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListLeaveGrants::route('/'), 'create' => Pages\CreateLeaveGrant::route('/create')];
    }
}
