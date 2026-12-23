<?php

namespace App\Filament\Resources\Users;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * アカウント（管理者だけ）。社員マスタの社員1人に1つ。役割は 担当・責任者・管理者（kvgw と同じ）。
 * パスワードは「パスワードを発行する」で作り、その場で1回だけ見せる（画面にも URL にも残さない）。本人は最初に変える。
 * アカウントは消さない（使うを外す）。
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static ?string $modelLabel = 'アカウント';

    protected static ?string $pluralModelLabel = 'アカウント';

    protected static ?string $navigationLabel = 'アカウント';

    protected static string|\UnitEnum|null $navigationGroup = '設定';

    protected static ?int $navigationSort = 51;

    protected static ?string $slug = 'users';

    public static function canAccess(): bool { return (bool) auth()->user()?->isAdmin(); }

    public static function canCreate(): bool { return ! config('kattend.demo') && (bool) auth()->user()?->isAdmin(); }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool { return static::canCreate(); }

    public static function canDeleteAny(): bool { return false; }

    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool { return false; }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Select::make('employee_id')->label('社員')->required()->searchable()->unique(ignoreRecord: true)
                ->options(fn () => Employee::orderBy('no')->get()->mapWithKeys(fn ($e) => [$e->id => $e->label()]))
                ->live()->afterStateUpdated(function ($state, $set, $get) {
                    if ($e = Employee::find($state)) {
                        $get('login_id') ?: $set('login_id', $e->no);
                        $get('name') ?: $set('name', $e->name);
                        $get('email') ?: $set('email', $e->email);
                    }
                }),
            TextInput::make('login_id')->label('ログインID')->required()->unique(ignoreRecord: true)->maxLength(40)->helperText('はじめは社員番号'),
            TextInput::make('name')->label('表示する名前')->required(),
            TextInput::make('email')->label('メール')->email()->unique(ignoreRecord: true)->helperText('Google Workspace／Microsoft 365 で入るときに照らし合わせます'),
            Select::make('role')->label('役割')->options(User::ROLES)->default('staff')->required()
                ->helperText('担当＝自分の打刻と申請／責任者＝部署の人の勤怠を見る・承認／管理者＝全員・設定・月の締め・CSV'),
            Toggle::make('active')->label('使う（外すとログインできません）')->default(true)->inline(false),
        ]);
    }

    public static function issuePasswordAction(): Action
    {
        return Action::make('issuePassword')->label('パスワードを発行する')->icon('heroicon-o-key')->color('gray')
            ->visible(fn () => static::canCreate())
            ->requiresConfirmation()->modalHeading('パスワードを発行しますか')
            ->modalDescription('新しいパスワードを作り、この画面に1回だけ表示します。今のパスワードは使えなくなります。本人には、最初にログインしたら変えるよう伝えてください。')
            ->action(function (User $record) {
                $pw = Str::password(14, symbols: false);
                $record->forceFill(['password' => $pw, 'must_change_password' => true])->save();
                AuditLog::note('account', $record->login_id.' のパスワードを発行した', auth()->user(), 'user:'.$record->id);
                Notification::make()->title('パスワードを発行しました（この表示は1回だけです）')
                    ->body($record->login_id.' のパスワード: '.$pw)->success()->persistent()->send();
            });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('login_id')->label('ログインID')->searchable()->sortable(),
                TextColumn::make('name')->label('名前')->weight('bold')->searchable()->description(fn (User $r) => $r->email),
                TextColumn::make('employee.department.name')->label('部署')->placeholder('—'),
                TextColumn::make('role')->label('役割')->badge()->formatStateUsing(fn ($state, User $r) => $r->roleLabel()),
                IconColumn::make('active')->label('使う')->boolean(),
                TextColumn::make('last_login_at')->label('最後のログイン')->dateTime('Y-m-d H:i')->placeholder('—')->visibleFrom('md'),
            ])
            ->defaultSort('login_id')
            ->recordActions([EditAction::make(), static::issuePasswordAction()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListUsers::route('/'), 'create' => Pages\CreateUser::route('/create'), 'edit' => Pages\EditUser::route('/{record}/edit')];
    }
}
