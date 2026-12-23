<?php

namespace App\Filament\Resources\WorkPatterns;

use App\Models\WorkPattern;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** 勤務パターン（管理者）。始業・終業・休憩・所定の勤務日・法定休日の曜日 */
class WorkPatternResource extends Resource
{
    protected static ?string $model = WorkPattern::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $modelLabel = '勤務パターン';

    protected static ?string $pluralModelLabel = '勤務パターン';

    protected static ?string $navigationLabel = '勤務パターン';

    protected static string|\UnitEnum|null $navigationGroup = '設定';

    protected static ?int $navigationSort = 55;

    protected static ?string $slug = 'work-patterns';

    public static function canAccess(): bool { return (bool) auth()->user()?->isAdmin(); }

    public static function canCreate(): bool { return ! config('kattend.demo') && (bool) auth()->user()?->isAdmin(); }

    public static function canEdit(Model $record): bool { return static::canCreate(); }

    public static function canDelete(Model $record): bool { return false; }

    public static function form(Schema $schema): Schema
    {
        $hm = fn (string $n, string $l) => TextInput::make($n)->label($l)->required()->regex('/^([01]\d|2[0-3]):[0-5]\d$/')->placeholder('09:00')
            ->validationMessages(['regex' => '09:00 の形で入れてください。']);
        return $schema->columns(4)->components([
            TextInput::make('name')->label('名前')->required()->columnSpan(2)->placeholder('日勤'),
            $hm('start_time', '始業'),
            $hm('end_time', '終業'),
            TextInput::make('break_minutes')->label('休憩（分）')->numeric()->minValue(0)->default(60)->required(),
            Select::make('legal_holiday_dow')->label('法定休日の曜日')->options(WorkPattern::DOW)->default(0)->required(),
            Toggle::make('active')->label('使う')->default(true)->inline(false),
            CheckboxList::make('workdays')->label('所定の勤務日')->options(WorkPattern::DOW)->columns(7)->columnSpanFull()->default(['1', '2', '3', '4', '5'])
                ->formatStateUsing(fn ($state) => is_string($state) ? array_filter(explode(',', $state), fn ($v) => $v !== '') : $state)
                ->dehydrateStateUsing(fn ($state) => implode(',', (array) $state)),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('名前')->weight('bold'),
                TextColumn::make('times')->label('時間')->state(fn (WorkPattern $p) => $p->start_time.'〜'.$p->end_time.'（休憩 '.$p->break_minutes.'分・所定 '.\App\Services\Attendance::hm($p->scheduledMinutes()).'）'),
                TextColumn::make('workdays')->label('勤務日')->formatStateUsing(fn ($state, WorkPattern $p) => implode('', array_map(fn ($d) => WorkPattern::DOW[$d], $p->workdayList()))),
                TextColumn::make('legal_holiday_dow')->label('法定休日')->formatStateUsing(fn ($state) => WorkPattern::DOW[(int) $state].'曜'),
                IconColumn::make('active')->label('使う')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListWorkPatterns::route('/'), 'create' => Pages\CreateWorkPattern::route('/create'), 'edit' => Pages\EditWorkPattern::route('/{record}/edit')];
    }
}
