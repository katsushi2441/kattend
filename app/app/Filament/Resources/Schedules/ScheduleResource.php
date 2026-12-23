<?php

namespace App\Filament\Resources\Schedules;

use App\Models\Employee;
use App\Models\MonthClose;
use App\Models\Schedule;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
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

/** 予定（勤務パターンと違う日だけ入れる: 祝日・振替・シフトの変更）。管理者と、部署の人の予定を受け持つ責任者。締めた月は直せない */
class ScheduleResource extends Resource
{
    protected static ?string $model = Schedule::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static ?string $modelLabel = '予定';

    protected static ?string $pluralModelLabel = '予定（勤務パターンと違う日）';

    protected static ?string $navigationLabel = '予定';

    protected static string|\UnitEnum|null $navigationGroup = '設定';

    protected static ?int $navigationSort = 56;

    protected static ?string $slug = 'schedules';

    public static function canAccess(): bool { return (bool) auth()->user()?->isChief(); }

    public static function canCreate(): bool { return (bool) auth()->user()?->isChief(); }

    public static function canEdit(Model $record): bool { return static::canCreate() && ! MonthClose::isClosed($record->date->toDateString()) && auth()->user()->canSeeEmployee($record->employee_id); }

    public static function canDelete(Model $record): bool { return static::canEdit($record); }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('employee')->whereIn('employee_id', auth()->user()?->visibleEmployeeIds() ?? []);
    }

    public static function form(Schema $schema): Schema
    {
        $hm = fn (string $n, string $l) => TextInput::make($n)->label($l)->regex('/^([01]\d|2[0-3]):[0-5]\d$/')->placeholder('09:00')
            ->validationMessages(['regex' => '09:00 の形で入れてください。']);
        return $schema->columns(3)->components([
            Select::make('employee_id')->label('社員')->required()->searchable()
                ->options(fn () => Employee::whereIn('id', auth()->user()->visibleEmployeeIds())->where('status', '!=', 'retired')->orderBy('no')->get()->mapWithKeys(fn ($e) => [$e->id => $e->label()])),
            DatePicker::make('date')->label('日付')->required()
                ->rule(fn () => function ($attr, $value, $fail) {
                    if ($value && MonthClose::isClosed((string) $value)) {
                        $fail('その月は締めてあります。');
                    }
                }),
            Select::make('kind')->label('日の種類')->options(Schedule::KINDS)->required()->default('work'),
            $hm('start_time', '始業（出勤日のとき・空なら勤務パターン）'),
            $hm('end_time', '終業'),
            TextInput::make('break_minutes')->label('休憩（分）')->numeric()->minValue(0),
            TextInput::make('memo')->label('メモ')->placeholder('祝日・振替休日・シフト変更')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('date')->label('日付')->date('Y-m-d')->sortable(),
                TextColumn::make('employee.name')->label('社員')->searchable(),
                TextColumn::make('kind')->label('日の種類')->badge()->formatStateUsing(fn ($state) => Schedule::KINDS[$state] ?? $state),
                TextColumn::make('times')->label('時間')->state(fn (Schedule $s) => $s->kind === 'work' && $s->start_time ? $s->start_time.'〜'.$s->end_time : '—'),
                TextColumn::make('memo')->label('メモ')->placeholder('—'),
            ])
            ->defaultSort('date', 'desc')
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSchedules::route('/'), 'create' => Pages\CreateSchedule::route('/create'), 'edit' => Pages\EditSchedule::route('/{record}/edit')];
    }
}
