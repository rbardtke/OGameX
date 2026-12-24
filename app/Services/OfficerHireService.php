<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Enums\Officer;
use OGame\Models\User;

/**
 * Hiring officers with Dark Matter on the Officers page: one officer or the Commanding Staff (all five), for a week
 * or three months. A hire adds its time to an officer that is still active.
 */
class OfficerHireService
{
    /**
     * The Commanding Staff: all five officers in one hire.
     */
    public const string COMMANDING_STAFF = 'commanding_staff';

    /**
     * Hire durations in days.
     *
     * @var array<string, int>
     */
    public const array DURATIONS = [
        'week' => 7,
        'three_months' => 90,
    ];

    /**
     * Default Dark Matter prices per duration; the admin sets the real ones in the server settings. The Commander's
     * are live (Officers page); the others come from the OGame wiki's officer table and are not verified.
     *
     * @var array<string, array<string, int>>
     */
    public const array PRICES = [
        'commander' => ['week' => 10000, 'three_months' => 100000],
        'admiral' => ['week' => 5000, 'three_months' => 50000],
        'engineer' => ['week' => 5000, 'three_months' => 50000],
        'geologist' => ['week' => 12500, 'three_months' => 125000],
        'technocrat' => ['week' => 5000, 'three_months' => 50000],
        self::COMMANDING_STAFF => ['week' => 31500, 'three_months' => 315000],
    ];

    public function __construct(private DarkMatterService $darkMatterService, private SettingsService $settingsService)
    {
    }

    /**
     * Server setting holding the price of a hire for a duration.
     */
    public static function settingKey(string $key, string $duration): string
    {
        return 'officer_price_' . $key . '_' . $duration;
    }

    /**
     * Dark Matter price of a hire for a duration: the server setting, else the default (null when unknown).
     */
    public function price(string $key, string $duration): int|null
    {
        $default = self::PRICES[$key][$duration] ?? null;
        if ($default === null) {
            return null;
        }

        return max(0, (int)$this->settingsService->get(self::settingKey($key, $duration), $default));
    }

    /**
     * All prices, keyed like PRICES.
     *
     * @return array<string, array<string, int>>
     */
    public function prices(): array
    {
        $prices = [];
        foreach (self::PRICES as $key => $durations) {
            foreach (array_keys($durations) as $duration) {
                $prices[$key][$duration] = (int)$this->price($key, $duration);
            }
        }

        return $prices;
    }

    /**
     * The officers a hire key stands for.
     *
     * @return array<Officer>
     */
    public function officersFor(string $key): array
    {
        if ($key === self::COMMANDING_STAFF) {
            return Officer::cases();
        }
        $officer = Officer::tryFrom($key);

        return $officer === null ? [] : [$officer];
    }

    /**
     * Hires an officer (or the Commanding Staff) for a duration: pays the Dark Matter and extends each officer.
     *
     * @throws Exception when the hire or duration is unknown or the Dark Matter is not enough.
     */
    public function hire(PlayerService $player, string $key, string $duration): void
    {
        $officers = $this->officersFor($key);
        $price = $this->price($key, $duration);
        if ($officers === [] || $price === null) {
            throw new Exception(__('t_ingame.premium.hire_unknown'));
        }

        // Bring the planets' resources up to now before production changes with the officers.
        foreach ($player->planets->all() as $planet) {
            $planet->update();
        }

        DB::transaction(function () use ($player, $officers, $price, $key, $duration): void {
            // The time is added to what the officers have now: another request may have hired them since the player was loaded.
            $user = User::query()->whereKey($player->getId())->lockForUpdate()->firstOrFail();
            if ($user->dark_matter < $price) {
                throw new Exception(__('t_ingame.premium.hire_not_enough_dm'));
            }
            $this->darkMatterService->debit($user, $price, DarkMatterTransactionType::OFFICER->value, 'Hiring ' . $key . ' (' . $duration . ')');

            $now = Date::now();
            foreach ($officers as $officer) {
                $until = $user->{$officer->expiryColumn()};
                $from = $until instanceof Carbon && $until->greaterThan($now) ? $until : $now;
                $user->{$officer->expiryColumn()} = $from->copy()->addDays(self::DURATIONS[$duration]);
            }
            $user->save();
        });
        $player->getUser()->refresh();

        // Officers change production and energy, which are cached on the planets.
        foreach ($player->planets->all() as $planet) {
            $planet->updateResourceProductionStats();
        }

        resolve(UniverseRewardsService::class)->track($player->getId(), 'buy_officer');
    }
}
