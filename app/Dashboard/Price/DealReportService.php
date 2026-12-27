<?php

declare(strict_types=1);

namespace App\Dashboard\Price;

use App\Dashboard\Mail\Mailer;
use DateTimeImmutable;
use PDO;

/**
 * Dzienny raport okazji e-mailem (zadanie w tle): raz dziennie około 18:00, zaraz po sprawdzeniu cen w bieżącym oknie
 * (przy 6 h: o 18:00; przy 12/24 h ceny są z 12:00 / północy), a gdy sprawdzenie się nie uda – najpóźniej o 20:00.
 * Bez okazji (ani nowych, ani trwających, ani zakończonych) i z aktualnymi cenami e-mail nie wychodzi.
 */
final readonly class DealReportService
{
    public const FROM_HOUR = 18;

    public const FALLBACK_HOUR = 20;

    private const STALE_AFTER = 86400;

    private const KEY = 'deal_report_at';

    public function __construct(
        private PDO $pdo,
        private PriceSettings $settings,
        private Mailer $mailer,
        private ?string $appUrl = null,
    ) {}

    public function configured(): bool
    {
        return $this->mailer->configured();
    }

    /** Czy to już pora na dzisiejszy raport */
    public function due(DateTimeImmutable $now): bool
    {
        if ((int) $now->format('G') < self::FROM_HOUR) {
            return false;
        }
        $last = $this->lastReportAt();
        if ($last !== null && date('Y-m-d', (int) strtotime($last)) === $now->format('Y-m-d')) {
            return false;
        }
        $settings = $this->settings->get();
        $check = $settings['lastCheckAt'];
        $fresh = PriceSettings::slotStart($now, $settings['interval'])->getTimestamp();

        return ($check !== null && strtotime($check) >= $fresh) || (int) $now->format('G') >= self::FALLBACK_HOUR;
    }

    /**
     * Buduje raport, wysyła e-mail i zapamiętuje, co zostało zgłoszone.
     * $dryRun: tylko treść, bez wysyłki i bez zapisu.
     *
     * @return array{sent: bool, new: int, ongoing: int, ended: int, mail: DealMail}
     */
    public function run(DateTimeImmutable $now, bool $dryRun = false, ?string $to = null): array
    {
        $states = [];
        foreach ($this->pdo->query('SELECT * FROM deal_reports')->fetchAll() as $s) {
            $states[(int) $s['item_id']] = $s;
        }
        $report = DealReport::build($this->items(), $states, $this->lastReportAt(), $now);
        $settings = $this->settings->get();
        $check = $settings['lastCheckAt'];
        $stale = $check === null ? '' : (strtotime($check) < $now->getTimestamp() - self::STALE_AFTER ? $check : null);
        $mail = new DealMail($report, $settings, $now, $stale, $this->appUrl);
        $empty = $report['new'] === [] && $report['ongoing'] === [] && $report['ended'] === [];
        $result = [
            'sent' => false, 'new' => count($report['new']), 'ongoing' => count($report['ongoing']), 'ended' => count($report['ended']), 'mail' => $mail,
        ];
        if ($dryRun) {
            return $result;
        }
        if (! $empty || $stale !== null) {
            $this->mailer->send($mail->subject(), $mail->html(), $mail->text(), $to);
            $result['sent'] = true;
        }
        $this->save($report, $now);

        return $result;
    }

    /** @param array{states: array<int, array<string, mixed>>, delete: list<int>} $report */
    private function save(array $report, DateTimeImmutable $now): void
    {
        $own = ! $this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        $upsert = $this->pdo->prepare(
            'REPLACE INTO deal_reports (item_id, started_at, first_cents, reported_cents, reported_at, ended_at) VALUES (?, ?, ?, ?, ?, ?)',
        );
        foreach ($report['states'] as $id => $s) {
            $upsert->execute([$id, $s['started_at'], $s['first_cents'], $s['reported_cents'], $s['reported_at'], $s['ended_at']]);
        }
        $delete = $this->pdo->prepare('DELETE FROM deal_reports WHERE item_id = ?');
        foreach ($report['delete'] as $id) {
            $delete->execute([$id]);
        }
        $this->pdo->prepare('REPLACE INTO dashboard_settings (name, value) VALUES (?, ?)')->execute([self::KEY, $now->format('c')]);
        if ($own) {
            $this->pdo->commit();
        }
    }

    private function lastReportAt(): ?string
    {
        $stmt = $this->pdo->prepare('SELECT value FROM dashboard_settings WHERE name = ?');
        $stmt->execute([self::KEY]);
        $v = $stmt->fetchColumn();

        return $v === false ? null : (string) $v;
    }

    /**
     * Śledzone pozycje (gry i DLC „Do kupienia”) z nazwą sklepu, priorytetem gry i informacją, czy to kontynuacja
     * czekająca na poprzednią część (poprzednia w Do ogrania / Do kupienia / Do sprawdzenia – jak na stronie Ceny).
     *
     * @return list<array<string, mixed>>
     */
    public function items(): array
    {
        return $this->pdo->query(
            'SELECT p.*, COALESCE(g.title, d.title) AS title, dg.title AS game_title, s.name AS shop, og.priority,'
            ." CASE WHEN og.sequel_always_show = 0 AND pg.status IN ('do_ogrania', 'do_kupienia', 'do_sprawdzenia') THEN 1 ELSE 0 END AS waiting"
            .' FROM price_items p'
            .' LEFT JOIN games g ON g.id = p.game_id'
            .' LEFT JOIN dlcs d ON d.id = p.dlc_id'
            .' LEFT JOIN games dg ON dg.id = d.game_id'
            .' LEFT JOIN games og ON og.id = COALESCE(g.id, dg.id)'
            .' LEFT JOIN games pg ON pg.id = og.sequel_of'
            .' LEFT JOIN shops s ON s.id = p.best_shop_id'
            ." WHERE (g.status = 'do_kupienia') OR (d.status = 'do_kupienia' AND d.hidden = 0)",
        )->fetchAll();
    }
}
