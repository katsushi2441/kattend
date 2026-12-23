<?php

namespace App\Filament\Resources\AuditLogs;

use App\Models\AuditLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** 記録（打刻・修正の承認・締め・解除・CSV・社員とアカウントの変更・ログイン）。管理者だけが見る。消せない */
class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $modelLabel = '記録';

    protected static ?string $pluralModelLabel = '記録';

    protected static ?string $navigationLabel = '記録';

    protected static string|\UnitEnum|null $navigationGroup = '管理';

    protected static ?string $slug = 'audit-logs';

    public const ACTIONS = ['punch' => '打刻', 'punch_fix' => '打刻の修正', 'approve' => '申請の承認', 'close' => '月の締め', 'reopen' => '締めの解除', 'csv' => 'CSV',
        'employee' => '社員', 'account' => 'アカウント', 'login' => 'ログイン', 'leave_grant' => '有給の付与'];

    public static function canAccess(): bool { return (bool) auth()->user()?->isAdmin(); }

    public static function canCreate(): bool { return false; }

    public static function canEdit(Model $record): bool { return false; }

    public static function canDelete(Model $record): bool { return false; }

    public static function form(Schema $schema): Schema { return $schema; }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('at')->label('時刻')->dateTime('Y-m-d H:i:s')->sortable(),
                TextColumn::make('action')->label('何を')->badge()->formatStateUsing(fn ($state) => self::ACTIONS[$state] ?? $state),
                TextColumn::make('summary')->label('中身')->wrap()->searchable(),
                TextColumn::make('user_name')->label('だれが')->description(fn (AuditLog $l) => $l->actor === 'ai' ? 'AI' : null)->placeholder('—'),
                TextColumn::make('ip')->label('接続元')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([SelectFilter::make('action')->label('何を')->options(self::ACTIONS)])
            ->defaultSort('at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAuditLogs::route('/')];
    }
}
