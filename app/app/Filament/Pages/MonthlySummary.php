<?php

namespace App\Filament\Pages;

use App\Models\Employee;
use App\Models\MonthClose;
use App\Services\Attendance;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;

/** 月の集計（社員ごと）・月の締めと解除・給与ソフト向け CSV。責任者は部署の人を見る。締め・解除・CSV は管理者だけ */
class MonthlySummary extends Page
{
    protected string $view = 'filament.pages.monthly-summary';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static ?string $navigationLabel = '月の集計・締め';

    protected static ?string $title = '月の集計・締め';

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'monthly';

    #[Url]
    public ?string $ym = null;

    public static function canAccess(): bool { return (bool) auth()->user()?->isChief(); }

    public function mount(): void
    {
        $this->ym = preg_match('/^\d{4}-\d{2}$/', (string) $this->ym) ? $this->ym : substr(Attendance::workDate(), 0, 7);
    }

    public function shift(int $n): void
    {
        $this->ym = \Illuminate\Support\Carbon::parse($this->ym.'-01')->addMonths($n)->format('Y-m');
    }

    private function run(\Closure $fn, string $done): void
    {
        try {
            $fn();
            Notification::make()->title($done)->success()->send();
        } catch (\DomainException $e) {
            Notification::make()->title('できませんでした')->body(new HtmlString(nl2br(e($e->getMessage()))))->danger()->persistent()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        $closed = fn () => MonthClose::where('ym', $this->ym)->where('closed', true)->exists();
        return [
            Action::make('csvMonth')->label('給与ソフト向け CSV（月の合計）')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn () => auth()->user()->isAdmin())->url(fn () => route('csv', ['ym' => $this->ym, 'kind' => 'month'])),
            Action::make('csvDaily')->label('CSV（日ごと）')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn () => auth()->user()->isAdmin())->url(fn () => route('csv', ['ym' => $this->ym, 'kind' => 'daily'])),
            Action::make('close')->label('この月を締める')->icon('heroicon-o-lock-closed')->color('primary')
                ->visible(fn () => auth()->user()->isAdmin() && ! $closed())
                ->requiresConfirmation()->modalHeading(fn () => $this->ym.' を締めますか')
                ->modalDescription('締めると、この月の打刻・打刻の修正・申請と承認ができなくなります。解除は管理者が理由を書いて行います。')
                ->action(fn () => $this->run(fn () => MonthClose::close($this->ym, auth()->user()), $this->ym.' を締めました')),
            Action::make('reopen')->label('締めを解除する')->icon('heroicon-o-lock-open')->color('danger')
                ->visible(fn () => auth()->user()->isAdmin() && $closed())
                ->schema([Textarea::make('reason')->label('解除する理由（記録に残ります）')->required()->rows(3)])
                ->action(fn (array $data) => $this->run(fn () => MonthClose::reopen($this->ym, auth()->user(), (string) $data['reason']), $this->ym.' の締めを解除しました')),
        ];
    }

    protected function getViewData(): array
    {
        $u = auth()->user();
        $rows = Employee::with('department')->whereIn('id', $u->visibleEmployeeIds())->orderBy('no')->get()
            ->map(fn ($e) => Attendance::month($e, $this->ym))->filter(fn ($m) => $m['days'] !== [])->values();
        return ['rows' => $rows, 'closed' => MonthClose::where('ym', $this->ym)->where('closed', true)->first()];
    }
}
