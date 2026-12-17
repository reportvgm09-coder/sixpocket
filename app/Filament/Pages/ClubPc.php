<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\OwnerOnly;
use App\Hub\HubException;
use App\Hub\IssuePairingCode;
use App\Hub\ReplaceWarning;
use App\Hub\UnpairHub;
use App\Models\Activity;
use App\Models\Club;
use App\Models\Hub;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * The club PC (admin design, 9.9): whether it's in touch, what's waiting
 * either way, a pairing code for a new PC, and disconnecting it.
 */
class ClubPc extends Page
{
    use OwnerOnly;

    public const RELEASES = 'https://github.com/reportvgm09-coder/sixpocket/releases/latest';

    protected static string|\UnitEnum|null $navigationGroup = 'People and devices';

    protected static ?string $navigationLabel = 'Club PC';

    protected static ?string $title = 'Club PC';

    protected static ?string $slug = 'club-pc';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.club-pc';

    /** The code just given, shown once on this page. */
    public ?string $pairingCode = null;

    public ?string $codeValidUntil = null;

    protected function getHeaderActions(): array
    {
        $minutes = (int) config('sixpocket.hub.pairing_code_minutes');

        return [
            Action::make('pair')
                ->label(fn () => $this->hub() ? 'Pair a new PC' : 'Pair the club PC')
                ->icon('heroicon-o-link')
                ->modalHeading(fn () => $this->hub() ? 'Pair a new PC?' : 'Pair the club PC')
                ->modalDescription(fn () => $this->warning('Pairing')
                    ?? "You get a one-time code to type into the counter app on the club PC. It works for {$minutes} minutes.")
                ->schema(fn () => $this->warning('Pairing') ? [$this->force('Pair anyway')] : [])
                ->modalSubmitActionLabel('Get a code')
                ->action(function (array $data) use ($minutes) {
                    try {
                        $code = app(IssuePairingCode::class)->handle(Club::current(), now(), (bool) ($data['force'] ?? false));
                    } catch (HubException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();

                        return;
                    }

                    $this->pairingCode = $code;
                    $this->codeValidUntil = now()->addMinutes($minutes)->format('g:i A');
                    Activity::record('hub.pairing_code', Club::current(), auth()->user());
                }),
            Action::make('disconnect')
                ->label('Disconnect')
                ->color('danger')
                ->icon('heroicon-o-x-circle')
                ->visible(fn () => $this->hub() !== null)
                ->requiresConfirmation()
                ->modalHeading('Disconnect the club PC?')
                ->modalDescription(fn () => trim(($this->warning('Disconnecting') ?? '').' The counter moves back to this website, and the PC stops syncing until it is paired again.'))
                ->schema(fn () => $this->warning('Disconnecting') ? [$this->force('Disconnect anyway')] : [])
                ->action(function (array $data) {
                    $hub = $this->hub();

                    try {
                        app(UnpairHub::class)->handle(Club::current(), now(), (bool) ($data['force'] ?? false));
                    } catch (HubException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();

                        return;
                    }

                    $this->pairingCode = null;
                    Activity::record('hub.disconnected', $hub, auth()->user());
                    Notification::make()->success()->title('Disconnected. The counter is on the website again.')->send();
                }),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $hub = $this->hub();

        return [
            'hub' => $hub,
            'inTouch' => $hub?->last_seen_at?->gt(now()->subMinute()) ?? false,
            'waiting' => $hub?->waitingForPc() ?? 0,
            'releases' => self::RELEASES,
        ];
    }

    private function hub(): ?Hub
    {
        return Club::current()->hub()->first();
    }

    private function warning(string $doing): ?string
    {
        try {
            ReplaceWarning::check(Club::current(), now(), $doing);
        } catch (HubException $e) {
            return $e->getMessage();
        }

        return null;
    }

    private function force(string $label): Checkbox
    {
        return Checkbox::make('force')->label($label)->accepted()
            ->validationMessages(['accepted' => 'Tick this to go ahead and lose what the old PC hasn’t sent.']);
    }
}
