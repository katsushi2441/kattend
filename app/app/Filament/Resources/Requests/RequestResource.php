<?php

namespace App\Filament\Resources\Requests;

use App\Filament\Resources\Requests\RelationManagers\EventsRelationManager;
use App\Models\AttendanceRequest;
use App\Models\Punch;
use App\Services\Attendance;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * 勤怠の申請（打刻の修正・残業・休暇・休日出勤）。2026-12-23
 * 一覧に出るのは、本人の申請・自分が承認する申請・（責任者は部署の人・管理者はすべて）。
 * 中身を直せるのは本人だけで、下書きか差し戻しのあいだ。状態はボタンでしか動かない。
 */
class RequestResource extends Resource
{
    protected static ?string $model = AttendanceRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static ?string $modelLabel = '勤怠の申請';

    protected static ?string $pluralModelLabel = '勤怠の申請';

    protected static ?string $navigationLabel = '勤怠の申請';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'requests';

    public static function getEloquentQuery(): Builder
    {
        $u = auth()->user();
        $q = parent::getEloquentQuery()->with(['employee.department']);
        if (! $u || $u->isAdmin()) {
            return $q;
        }
        return $q->where(function (Builder $w) use ($u) {
            $w->where('employee_id', $u->employee_id)->orWhere('approver_user_id', $u->id);
            if ($u->role === 'chief') {
                $w->orWhere(fn (Builder $x) => $x->whereIn('employee_id', $u->visibleEmployeeIds())->where('status', '!=', 'draft'));
                $w->orWhere(fn (Builder $x) => $x->whereNull('approver_user_id')->where('status', 'submitted'));
            }
        });
    }

    public static function todoCount(): int
    {
        $u = auth()->user();
        if (! $u) {
            return 0;
        }
        return static::getEloquentQuery()->whereIn('status', ['submitted', 'rejected'])->get()
            ->filter(fn (AttendanceRequest $r) => $r->canApprove($u) || ($r->isOwn($u) && $r->status === 'rejected'))->count();
    }

    public static function getNavigationBadge(): ?string
    {
        $n = static::todoCount();
        return $n ? (string) $n : null;
    }

    public static function canCreate(): bool { return (bool) auth()->user()?->employee_id; }

    public static function canEdit(Model $record): bool { return $record->canEdit(auth()->user()); }

    public static function canDelete(Model $record): bool { return $record->isOwn(auth()->user()) && $record->status === 'draft'; }

    public static function canDeleteAny(): bool { return false; }

    public static function canView(Model $record): bool { return $record->canView(auth()->user()); }

    private static function run(\Closure $fn, string $done): void
    {
        try {
            $fn();
            Notification::make()->title($done)->success()->send();
        } catch (\DomainException $e) {
            Notification::make()->title('できませんでした')->body(new HtmlString(nl2br(e($e->getMessage()))))->danger()->persistent()->send();
        }
    }

    public static function flowActions(): array
    {
        $u = fn () => auth()->user();
        return [
            Action::make('submit')->label('申請する')->icon('heroicon-o-paper-airplane')->color('primary')
                ->visible(fn (AttendanceRequest $record) => $record->canSubmit($u()))
                ->requiresConfirmation()->modalHeading('この内容で申請しますか')->modalDescription('申請すると、承認されるか差し戻されるまで中身を直せません。')
                ->action(fn (AttendanceRequest $record) => self::run(fn () => $record->submit($u()), '申請しました')),
            Action::make('withdraw')->label('取り下げる')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->visible(fn (AttendanceRequest $record) => $record->canWithdraw($u()))
                ->requiresConfirmation()->modalHeading('申請を取り下げますか')->modalDescription('下書きに戻ります。')
                ->action(fn (AttendanceRequest $record) => self::run(fn () => $record->withdraw($u()), '取り下げました')),
            Action::make('approve')->label('承認する')->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn (AttendanceRequest $record) => $record->canApprove($u()))
                ->modalDescription(fn (AttendanceRequest $record) => $record->type === 'punch_fix' ? '承認すると、正しい時刻の打刻が足され、直す打刻には取り消しの印が付きます（打刻は消えません）。' : null)
                ->schema([Textarea::make('comment')->label('ひとこと（任意）')->rows(2)])
                ->action(fn (AttendanceRequest $record, array $data) => self::run(fn () => $record->approve($u(), (string) ($data['comment'] ?? '')), '承認しました')),
            Action::make('reject')->label('差し戻す')->icon('heroicon-o-arrow-uturn-down')->color('danger')
                ->visible(fn (AttendanceRequest $record) => $record->canReject($u()))
                ->schema([Textarea::make('reason')->label('差し戻す理由（申請した人に見えます）')->rows(3)->required()])
                ->action(fn (AttendanceRequest $record, array $data) => self::run(fn () => $record->reject($u(), (string) $data['reason']), '差し戻しました')),
        ];
    }

    /** 打刻の修正で選べる打刻（その日の本人の有効な打刻） */
    public static function punchOptions(?string $date): array
    {
        $e = auth()->user()?->employee;
        if (! $e || ! $date) {
            return [];
        }
        [$ws, $we] = Attendance::window($date, $e);
        return Punch::valid()->where('employee_id', $e->id)->where('at', '>=', $ws)->where('at', '<', $we)->orderBy('at')->get()
            ->mapWithKeys(fn ($p) => [$p->id => Punch::typeLabel($p->type).' '.$p->at->format('H:i:s')])->all();
    }

    public static function form(Schema $schema): Schema
    {
        $hm = fn (string $n, string $l) => TextInput::make($n)->label($l)->regex('/^([01]\d|2[0-3]):[0-5]\d$/')->placeholder('18:00')
            ->validationMessages(['regex' => '18:00 の形で入れてください。']);
        return $schema->columns(3)->components([
            Select::make('type')->label('申請の種類')->options(AttendanceRequest::TYPES)->required()->live()->default(fn () => request()->query('type', 'punch_fix')),
            DatePicker::make('date')->label('日付')->required()->live()->default(fn () => request()->query('date', today()->toDateString())),
            Select::make('leave_kind')->label('休暇の種類')->options(AttendanceRequest::LEAVE_KINDS)->visible(fn (Get $get) => $get('type') === 'leave')->required(fn (Get $get) => $get('type') === 'leave'),
            Select::make('punch_type')->label('どの打刻か')->options(Punch::TYPES)->visible(fn (Get $get) => $get('type') === 'punch_fix')->required(fn (Get $get) => $get('type') === 'punch_fix'),
            $hm('punch_time', '正しい時刻')->visible(fn (Get $get) => $get('type') === 'punch_fix')->required(fn (Get $get) => $get('type') === 'punch_fix'),
            Select::make('target_punch_id')->label('取り消す打刻（押し間違えたとき）')->options(fn (Get $get) => self::punchOptions($get('date')))
                ->placeholder('なし（押し忘れを足す）')->visible(fn (Get $get) => $get('type') === 'punch_fix'),
            $hm('start_time', '始まり')->visible(fn (Get $get) => in_array($get('type'), ['overtime', 'holiday_work'], true))->required(fn (Get $get) => in_array($get('type'), ['overtime', 'holiday_work'], true)),
            $hm('end_time', '終わり')->visible(fn (Get $get) => in_array($get('type'), ['overtime', 'holiday_work'], true))->required(fn (Get $get) => in_array($get('type'), ['overtime', 'holiday_work'], true)),
            Textarea::make('reason')->label('理由')->rows(2)->columnSpanFull()->placeholder('打刻を忘れた・お客様の対応で残業 など'),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(4)->components([
            TextEntry::make('status')->label('状態')->badge()->formatStateUsing(fn ($state) => AttendanceRequest::statusLabel($state))->color(fn ($state) => AttendanceRequest::STATUS_COLORS[$state] ?? 'gray'),
            TextEntry::make('no')->label('申請番号')->copyable(),
            TextEntry::make('employee.name')->label('申請した人'),
            TextEntry::make('employee.department.name')->label('部署')->placeholder('—'),
            TextEntry::make('type')->label('種類')->formatStateUsing(fn ($state) => AttendanceRequest::typeLabel($state)),
            TextEntry::make('date')->label('日付')->date('Y-m-d'),
            TextEntry::make('detail')->label('中身')->state(fn (AttendanceRequest $r) => $r->detail()),
            TextEntry::make('approver.name')->label('承認する人')->placeholder('責任者の役割の人'),
            TextEntry::make('reject_reason')->label('差し戻しの理由')->color('danger')->columnSpanFull()->visible(fn (AttendanceRequest $r) => $r->status === 'rejected'),
            TextEntry::make('reason')->label('理由')->placeholder('—')->columnSpanFull(),
            TextEntry::make('drafted_by_ai')->label('作った人')->state(fn (AttendanceRequest $r) => $r->drafted_by_ai ? 'AI が下書きを作った（本人が確かめて申請する）' : '本人')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('status')->label('状態')->badge()->formatStateUsing(fn ($state) => AttendanceRequest::statusLabel($state))->color(fn ($state) => AttendanceRequest::STATUS_COLORS[$state] ?? 'gray'),
                TextColumn::make('type')->label('種類')->formatStateUsing(fn ($state) => AttendanceRequest::typeLabel($state))->weight('bold')
                    ->description(fn (AttendanceRequest $r) => $r->no.'・'.($r->employee?->name ?? '')),
                TextColumn::make('date')->label('日付')->date('Y-m-d')->sortable(),
                TextColumn::make('detail')->label('中身')->state(fn (AttendanceRequest $r) => $r->detail()),
                TextColumn::make('employee.name')->label('申請した人')->searchable()->visibleFrom('md'),
                TextColumn::make('submitted_at')->label('申請した日')->date('m/d')->placeholder('—')->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')->label('状態')->options(AttendanceRequest::STATUSES),
                SelectFilter::make('type')->label('種類')->options(AttendanceRequest::TYPES),
            ])
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (AttendanceRequest $r) => self::getUrl('view', ['record' => $r]))
            ->recordActions([ViewAction::make()->label('開く'), EditAction::make()->label('直す')]);
    }

    public static function getRelations(): array { return [EventsRelationManager::class]; }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRequests::route('/'),
            'create' => Pages\CreateRequest::route('/create'),
            'view' => Pages\ViewRequest::route('/{record}'),
            'edit' => Pages\EditRequest::route('/{record}/edit'),
        ];
    }
}
