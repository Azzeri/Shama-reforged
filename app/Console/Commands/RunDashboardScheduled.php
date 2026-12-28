<?php

namespace App\Console\Commands;

use App\Dashboard\Dashboard;
use App\Dashboard\Screens\RecommendedGame;
use DateTimeImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use PDO;
use Throwable;

/**
 * Background work of the Entertainment module, meant to run every 15 minutes:
 * prices of the games to buy when the interval set on the Shops screen has
 * passed (and the next Eneba batch in between), once a day around 18:00 the deal
 * report e-mail, and once a day recommendations
 * and fresh data from the game database for games not owned yet or released in
 * the last three months (first the full data of games added from recommendations
 * that still wait for it).
 *
 * @author Mariusz Waloszczyk
 */
#[Signature('dashboard:scheduled {--force : Run every part now, whatever the last run was}')]
#[Description('Refresh game prices, recommendations and game database data')]
final class RunDashboardScheduled extends Command
{
    private const DAY = 86400;

    private const IGDB_REFRESH_AT = 'igdb_refresh_at';

    private const RECOMMENDATIONS_AT = 'recommendations_at';

    public function handle(): int
    {
        $force = (bool) $this->option('force');

        $this->prices($force);

        if ($this->isDue(self::IGDB_REFRESH_AT, $force)) {
            $this->gameDatabase();
        }

        if ($this->isDue(self::RECOMMENDATIONS_AT, $force)) {
            $this->recommendations();
        }

        $this->dealReport();

        return self::SUCCESS;
    }

    private function dealReport(): void
    {
        $reports = Dashboard::dealReports();
        $now = new DateTimeImmutable;

        if (! $reports->configured() || ! $reports->due($now)) {
            return;
        }

        try {
            $result = $reports->run($now);
            $this->line(sprintf(
                'Deal report: %s (new %d, ongoing %d, ended %d)',
                $result['sent'] ? 'sent' : 'no deals, not sent',
                $result['new'],
                $result['ongoing'],
                $result['ended'],
            ));
        } catch (Throwable $exception) {
            $this->line('Deal report: '.$exception->getMessage());
        }
    }

    private function prices(bool $force): void
    {
        if (! Dashboard::itad()->configured()) {
            $this->line('Prices: no IsThereAnyDeal key, skipped');

            return;
        }

        $prices = Dashboard::prices();

        try {
            if ($force || $prices->due()) {
                $result = $prices->check();
                $this->line(sprintf(
                    'Prices: %d items, matched %d, to match %d, deals %d',
                    $result['items'],
                    $result['matched'],
                    $result['pending'],
                    $result['deals'],
                ));

                return;
            }

            $checked = $prices->refreshEneba();

            if ($checked > 0) {
                $this->line(sprintf('Eneba: %d items checked', $checked));
            }
        } catch (Throwable $exception) {
            $this->line('Prices: '.$exception->getMessage());
        }
    }

    private function gameDatabase(): void
    {
        $statement = Dashboard::pdo()->prepare(
            'SELECT id FROM games WHERE igdb_id IS NOT NULL'
            ." AND (status IN ('do_sprawdzenia', 'do_kupienia', 'nie_warto') OR release_date >= ?)",
        );
        $statement->execute([now()->subMonths(3)->toDateString()]);
        $ids = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));

        try {
            $completed = RecommendedGame::completePending();
            if ($completed > 0) {
                $this->line(sprintf('Game database: %d games added from recommendations got their data', $completed));
            }
            $result = Dashboard::refresh()->run($ids);
            Dashboard::putSetting(self::IGDB_REFRESH_AT, date('c'));
            $this->line(sprintf(
                'Game database: %d games, filled %d, changes to review %d',
                $result['games'],
                $result['filled'],
                $result['changes'],
            ));
        } catch (Throwable $exception) {
            $this->line('Game database: '.$exception->getMessage());
        }
    }

    private function recommendations(): void
    {
        try {
            $result = Dashboard::recommendations()->refresh();
            Dashboard::putSetting(self::RECOMMENDATIONS_AT, date('c'));
            $this->line(sprintf(
                'Recommendations: classics %d, new %d, upcoming %d',
                $result['klasyki'] ?? 0,
                $result['nowosci'] ?? 0,
                $result['zapowiedzi'] ?? 0,
            ));
        } catch (Throwable $exception) {
            $this->line('Recommendations: '.$exception->getMessage());
        }
    }

    private function isDue(string $setting, bool $force): bool
    {
        $last = Dashboard::setting($setting);

        return $force || $last === null || strtotime($last) + self::DAY <= time() + 60;
    }
}
