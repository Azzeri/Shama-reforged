<?php

declare(strict_types=1);

namespace App\Dashboard\Price;

use DateTimeImmutable;

/**
 * Dzienny raport okazji: podział na nowe, trwające i zakończone względem tego, co było w poprzednich raportach.
 * - Nowa: pozycja nie była w raporcie, wróciła po ponad tygodniu przerwy albo potaniała o ≥ 5% względem
 *   najniższej zgłoszonej ceny (lub osiągnęła minimum historyczne, którego wcześniej nie miała) – „jeszcze taniej”.
 * - Trwająca: była już w raporcie i nie potaniała wyraźnie; wraca do trwających także po krótkiej przerwie (≤ 7 dni).
 * - Zakończona: przestała spełniać próg ponad dobę temu (krótkie wahnięcia ceny nie kończą okazji).
 * Czysta logika bez bazy – stan zapisuje DealReportService.
 */
final class DealReport
{
    public const CHEAPER = 0.95;

    public const END_AFTER = 86400;

    public const RESUME_WITHIN = 7 * 86400;

    /** Grupy w raporcie w kolejności strony Ceny: priorytet gry, a kontynuacje czekające na poprzednią część na końcu */
    public const GROUPS = ['na_oku' => 0, 'normalny' => 1, 'kiedys' => 2, 'czeka' => 3];

    /**
     * @param  list<array<string, mixed>>  $items  śledzone pozycje (price_items + title, game_title, shop)
     * @param  array<int, array<string, mixed>>  $states  wiersze deal_reports wg item_id
     * @param  string|null  $lastReportAt  poprzedni raport (null = pierwszy)
     * @return array{new: list<array<string, mixed>>, ongoing: list<array<string, mixed>>, ended: list<array<string, mixed>>,
     *     states: array<int, array<string, mixed>>, delete: list<int>}
     */
    public static function build(array $items, array $states, ?string $lastReportAt, DateTimeImmutable $now): array
    {
        $at = $now->format('c');
        $ts = $now->getTimestamp();
        $new = $ongoing = $ended = [];
        $save = [];
        $seen = [];
        foreach ($items as $item) {
            $id = (int) $item['id'];
            $seen[$id] = true;
            $state = $states[$id] ?? null;
            $price = $item['best_cents'] !== null ? (int) $item['best_cents'] : null;

            if ((bool) $item['deal'] && $price !== null) {
                $low = $item['history_low_cents'] !== null ? (int) $item['history_low_cents'] : null;
                $fresh = static fn (string $started): array => [
                    'started_at' => $started, 'first_cents' => $price, 'reported_cents' => $price, 'reported_at' => $at, 'ended_at' => null,
                ];
                if ($state === null) {
                    // Pierwszy raport: okazje trwające już ponad dobę nie są „nowe”
                    $since = $item['deal_since'] ?? $at;
                    $old = $lastReportAt === null && strtotime((string) $since) < $ts - self::END_AFTER;
                    $save[$id] = $fresh($old ? (string) $since : $at);
                    if ($old) {
                        $ongoing[] = self::entry($item, $save[$id], $ts);
                    } else {
                        $new[] = self::entry($item, $save[$id], $ts) + ['kind' => 'new'];
                    }

                    continue;
                }
                $reported = (int) $state['reported_cents'];
                $cheaper = $price <= (int) floor($reported * self::CHEAPER)
                    || ($low !== null && $price <= $low && $reported > $low);
                if ($state['ended_at'] !== null && strtotime((string) $state['ended_at']) < $ts - self::RESUME_WITHIN) {
                    $save[$id] = $fresh($at);
                    $new[] = self::entry($item, $save[$id], $ts) + ['kind' => 'new'];

                    continue;
                }
                $save[$id] = [
                    'started_at' => $state['started_at'], 'first_cents' => (int) $state['first_cents'],
                    'reported_cents' => min($reported, $price), 'reported_at' => $at, 'ended_at' => null,
                ];
                if ($cheaper) {
                    $new[] = self::entry($item, $save[$id], $ts) + ['kind' => 'cheaper', 'previous' => $reported];
                } else {
                    $ongoing[] = self::entry($item, $save[$id], $ts);
                }

                continue;
            }

            // Brak okazji: koniec dopiero po dobie bez spełnienia progu
            if ($state === null || $state['ended_at'] !== null) {
                continue;
            }
            $lastDeal = $item['deal_seen_at'] !== null ? strtotime((string) $item['deal_seen_at']) : 0;
            if ($lastDeal >= $ts - self::END_AFTER) {
                continue;
            }
            $save[$id] = ['ended_at' => $at] + $state;
            $ended[] = self::entry($item, $save[$id], $ts) + ['reported' => (int) $state['reported_cents']];
        }

        // Pozycje, których już nie śledzimy (kupione, zmieniony status) i dawno zakończone – stan do usunięcia
        $delete = [];
        foreach ($states as $id => $state) {
            if (! isset($seen[$id])
                || ($state['ended_at'] !== null && ! isset($save[$id]) && strtotime((string) $state['ended_at']) < $ts - self::RESUME_WITHIN)) {
                $delete[] = (int) $id;
            }
        }

        $rank = static fn (array $e): int => self::GROUPS[$e['group']] ?? 1;
        usort($new, static fn (array $a, array $b): int => [$rank($a), self::lowRatio($a), -$a['cut']] <=> [$rank($b), self::lowRatio($b), -$b['cut']]);
        usort($ongoing, static fn (array $a, array $b): int => [$rank($a), -$a['cut'], $a['title']] <=> [$rank($b), -$b['cut'], $b['title']]);
        usort($ended, static fn (array $a, array $b): int => strcmp($a['title'], $b['title']));

        return ['new' => $new, 'ongoing' => $ongoing, 'ended' => $ended, 'states' => $save, 'delete' => $delete];
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private static function entry(array $item, array $state, int $now): array
    {
        return [
            'id' => (int) $item['id'],
            'title' => $item['game_title'] !== null ? $item['game_title'].': '.$item['title'] : (string) $item['title'],
            'dlc' => $item['game_title'] !== null,
            'group' => (bool) ($item['waiting'] ?? false) ? 'czeka' : (string) ($item['priority'] ?? 'normalny'),
            'price' => $item['best_cents'] !== null ? (int) $item['best_cents'] : null,
            'regular' => $item['best_regular_cents'] !== null ? (int) $item['best_regular_cents'] : null,
            'cut' => (int) ($item['best_cut'] ?? 0),
            'shop' => $item['shop'] ?? null,
            'url' => $item['best_url'] ?? null,
            'voucher' => $item['best_voucher'] ?? null,
            'low' => $item['history_low_cents'] !== null ? (int) $item['history_low_cents'] : null,
            'rule' => $item['threshold_rule'] ?? null,
            'ruleValue' => $item['threshold_value'] !== null ? (int) $item['threshold_value'] : null,
            'first' => (int) $state['first_cents'],
            'days' => max(0, intdiv($now - (int) strtotime((string) $state['started_at']), 86400)),
        ];
    }

    /** @param array<string, mixed> $e jak blisko minimum historycznego (1.0 = równo) */
    private static function lowRatio(array $e): float
    {
        return $e['low'] !== null && $e['low'] > 0 && $e['price'] !== null ? $e['price'] / $e['low'] : 99.0;
    }
}
