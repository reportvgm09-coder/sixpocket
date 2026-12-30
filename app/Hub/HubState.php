<?php

namespace App\Hub;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The club PC's record of its link with the website, kept in hub_settings.
 * Saving writes only the values that changed, so the sync process and the
 * counter never overwrite each other's news.
 */
final class HubState
{
    private const TIMES = ['lastContactAt' => 'last_contact_at', 'caughtUpAt' => 'caught_up_at', 'refreshedAt' => 'refreshed_at', 'backOnlineAt' => 'back_online_at'];

    private const INTS = ['clubId' => 'club_id', 'cursor' => 'cursor', 'clockOffsetSeconds' => 'clock_offset_seconds', 'backOnlineBookings' => 'back_online_bookings'];

    private const STRINGS = ['website' => 'website', 'stopped' => 'stopped'];

    private const BOOLS = ['replaced' => 'replaced', 'updateNeeded' => 'update_needed', 'fast' => 'fast'];

    public ?string $website = null;

    public ?int $clubId = null;

    public int $cursor = 0;

    public ?CarbonImmutable $lastContactAt = null;

    public ?CarbonImmutable $caughtUpAt = null;

    public ?CarbonImmutable $refreshedAt = null;

    /** Website time minus PC time. */
    public int $clockOffsetSeconds = 0;

    /** Why sync stopped at an entry the website refused, until it goes through. */
    public ?string $stopped = null;

    public bool $replaced = false;

    public bool $updateNeeded = false;

    /** Someone has the website's Tables page open: look every second. */
    public bool $fast = false;

    public ?CarbonImmutable $backOnlineAt = null;

    public int $backOnlineBookings = 0;

    /** @var array<string, ?string> */
    private array $loaded = [];

    public static function load(): self
    {
        $state = new self;
        $state->loaded = DB::table('hub_settings')->pluck('value', 'key')->all();
        $raw = $state->loaded;

        foreach (self::TIMES as $property => $key) {
            $state->{$property} = isset($raw[$key]) ? CarbonImmutable::parse($raw[$key]) : null;
        }
        foreach (self::INTS as $property => $key) {
            $state->{$property} = isset($raw[$key]) ? (int) $raw[$key] : ($property === 'clubId' ? null : 0);
        }
        foreach (self::STRINGS as $property => $key) {
            $state->{$property} = $raw[$key] ?? null;
        }
        foreach (self::BOOLS as $property => $key) {
            $state->{$property} = ($raw[$key] ?? '0') === '1';
        }

        return $state;
    }

    public function save(): void
    {
        foreach ($this->values() as $key => $value) {
            if (($this->loaded[$key] ?? null) !== $value) {
                self::put($key, $value);
                $this->loaded[$key] = $value;
            }
        }
    }

    public function token(): ?string
    {
        $sealed = $this->loaded['token'] ?? null;

        return $sealed === null ? null : app(SecretBox::class)->decrypt($sealed);
    }

    public function setToken(string $token): void
    {
        $sealed = app(SecretBox::class)->encrypt($token);
        self::put('token', $sealed);
        $this->loaded['token'] = $sealed;
    }

    public function isPaired(): bool
    {
        return $this->clubId !== null && isset($this->loaded['token']);
    }

    public function isOnline(CarbonInterface $now): bool
    {
        return $this->lastContactAt !== null
            && $this->lastContactAt->gt($now->copy()->subSeconds((int) config('sixpocket.hub.offline_after_seconds')));
    }

    /**
     * The club this PC serves, without loading the rest.
     */
    public static function clubId(): ?int
    {
        $id = DB::table('hub_settings')->where('key', 'club_id')->value('value');

        return $id === null ? null : (int) $id;
    }

    /**
     * @return array<string, ?string>
     */
    private function values(): array
    {
        $values = [];
        foreach (self::TIMES as $property => $key) {
            $values[$key] = $this->{$property}?->format('Y-m-d H:i:s');
        }
        foreach (self::INTS as $property => $key) {
            $values[$key] = $this->{$property} === null ? null : (string) $this->{$property};
        }
        foreach (self::STRINGS as $property => $key) {
            $values[$key] = $this->{$property};
        }
        foreach (self::BOOLS as $property => $key) {
            $values[$key] = $this->{$property} ? '1' : '0';
        }

        return $values;
    }

    private static function put(string $key, ?string $value): void
    {
        $query = DB::table('hub_settings')->where('key', $key);
        $query->exists() ? $query->update(['value' => $value]) : DB::table('hub_settings')->insert(['key' => $key, 'value' => $value]);
    }
}
