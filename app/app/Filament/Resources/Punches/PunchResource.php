<?php

namespace App\Filament\Resources\Punches;

use App\Models\Punch;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** 打刻の記録（見るだけ）。丸めない生データ。取り消した打刻も消さずに出す */
class PunchResource extends Resource
{
    protected static ?string $model = Punch::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected static ?string $modelLabel = '打刻';

    protected static ?string $pluralModelLabel = '打刻の記録';

    protected static ?string $navigationLabel = '打刻の記録';

    protected static ?int $navigationSort = 25;

    protected static ?string $slug = 'punches';

    public static function canCreate(): bool { return false; }

    public static function canEdit(Model $record): bool { return false; }

    public static function canDelete(Model $record): bool { return false; }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('employee')->whereIn('employee_id', auth()->user()?->visibleEmployeeIds() ?? []);
    }

    public static function form(Schema $schema): Schema { return $schema; }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('at')->label('時刻')->dateTime('Y-m-d H:i:s')->sortable(),
                TextColumn::make('employee.name')->label('社員')->searchable()->description(fn (Punch $p) => $p->employee?->no),
                TextColumn::make('type')->label('打刻')->badge()->formatStateUsing(fn ($state) => Punch::typeLabel($state))
                    ->color(fn ($state) => ['in' => 'success', 'out' => 'gray', 'break_start' => 'warning', 'break_end' => 'info'][$state] ?? 'gray'),
                TextColumn::make('source')->label('どこから')->formatStateUsing(fn ($state, Punch $p) => $state === 'correction' ? '申請の承認で足した' : 'ブラウザ'),
                TextColumn::make('voided_at')->label('取り消し')->dateTime('Y-m-d H:i')->placeholder('—')->color('danger'),
                TextColumn::make('ip')->label('接続元')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')->label('打刻')->options(Punch::TYPES),
                TernaryFilter::make('voided')->label('取り消した打刻')->nullable()->attribute('voided_at')
                    ->trueLabel('取り消したものだけ')->falseLabel('有効なものだけ'),
            ])
            ->defaultSort('at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPunches::route('/')];
    }
}
