<?php

declare(strict_types=1);

namespace App\Dashboard\Price;

use App\Dashboard\Game\ValidationError;
use App\Dashboard\Sql;
use PDO;

/**
 * Śledzenie cen gier i DLC ze statusem „Do kupienia” (IsThereAnyDeal, PLN, Polska).
 * - Dopasowanie: Steam appid (pewne) albo tytuł; niepewne → „Do dopasowania ręcznie” z propozycjami.
 * - Odczyt: tylko włączone sklepy; odrzucamy śmieci (oferty spoza Windows, konta, gifty, „random key”);
 *   każdy odczyt trafia do historii cen.
 * - Okazja: próg gry albo domyślny (rabat ≥ X%, minimum historyczne, kwota wpisana przy grze).
 */
final readonly class PriceService
{
    /** Duże, oficjalne sklepy włączone domyślnie */
    private const DEFAULT_SHOPS = [61, 35, 16, 37, 6, 36, 77, 48, 62, 52, 24, 42];

    /** Mniejsi pośrednicy z kluczami – pomijani, gdy włączone „Pomijaj sklepy z kluczami” */
    public const KEYSHOPS = [2, 13, 20, 65, 68, 70, 73, 74, 75, 76, 78];

    /** Sklepy bez gier na Windows */
    private const SKIPPED_SHOPS = [47];

    /** Oferty i propozycje, które nas nie interesują */
    private const JUNK = '/\b(accounts?|konto|gift|random|mystery|soundtrack|ost|artbook|wallpapers?|season pass bundle)\b/i';

    private const EDITIONS = '/\b(deluxe|gold|goty|game of the year|complete|ultimate|definitive|collector\'?s|premium|digital|enhanced|bundle|edition)\b/i';

    private const CHUNK = 200;

    /** Eneba (Cloudflare) blokuje serie zapytań: na przebieg (co 15 min) 10 najdawniej sprawdzanych pozycji, 5 s przerwy */
    private const ENEBA_BATCH = 10;

    private const ENEBA_PAUSE_US = 5_000_000;

    public function __construct(
        private PDO $pdo,
        private ItadClient $itad,
        private PriceSettings $settings,
        private EnebaClient $eneba = new EnebaClient,
    ) {}

    /** Lista sklepów z IsThereAnyDeal (nowe sklepy: włączone tylko duże, oficjalne) */
    public function syncShops(): void
    {
        $known = array_map('intval', $this->pdo->query('SELECT id FROM shops')->fetchAll(PDO::FETCH_COLUMN));
        $insert = $this->pdo->prepare('INSERT INTO shops (id, name, enabled, games) VALUES (?, ?, ?, ?)');
        $update = $this->pdo->prepare('UPDATE shops SET name = ?, games = ? WHERE id = ?');
        foreach ($this->itad->shops() as $shop) {
            if (in_array($shop['id'], self::SKIPPED_SHOPS, true) || ($shop['games'] ?? 0) === 0) {
                continue;
            }
            if (in_array((int) $shop['id'], $known, true)) {
                $update->execute([$shop['title'], $shop['games'], $shop['id']]);

                continue;
            }
            $enabled = in_array($shop['id'], self::DEFAULT_SHOPS, true) ? 1 : 0;
            $insert->execute([$shop['id'], $shop['title'], $enabled, $shop['games']]);
        }
    }

    /** @return list<array<string, mixed>> */
    public function shops(): array
    {
        $skip = $this->settings->get()['skipKeyshops'];
        $matched = $this->pdo->query(
            "SELECT best_shop_id, COUNT(*) FROM price_items WHERE match_state IN ('auto', 'manual') AND best_shop_id IS NOT NULL GROUP BY 1",
        )->fetchAll(PDO::FETCH_KEY_PAIR);
        $rows = $this->pdo->query('SELECT * FROM shops ORDER BY enabled DESC, games DESC')->fetchAll();

        return array_map(static fn (array $s): array => [
            'id' => (int) $s['id'],
            'name' => $s['name'],
            'enabled' => (bool) $s['enabled'],
            'source' => $s['source'],
            'keyshop' => in_array((int) $s['id'], self::KEYSHOPS, true) || $s['source'] === 'eneba',
            'blocked' => $skip && in_array((int) $s['id'], self::KEYSHOPS, true),
            'lastCheckedAt' => $s['last_checked_at'],
            'lastError' => $s['last_error'],
            'bestIn' => (int) ($matched[$s['id']] ?? 0),
        ], $rows);
    }

    public function setShop(int $id, bool $enabled): void
    {
        $this->pdo->prepare('UPDATE shops SET enabled = ? WHERE id = ?')->execute([$enabled ? 1 : 0, $id]);
    }

    /**
     * Pełne sprawdzenie: pozycje do śledzenia, dopasowanie nowych, odczyt cen.
     *
     * @return array{items: int, matched: int, pending: int, deals: int}
     */
    public function check(): array
    {
        if ($this->pdo->query('SELECT COUNT(*) FROM shops WHERE source = \'itad\'')->fetchColumn() === 0) {
            $this->syncShops();
        }
        $this->syncItems();
        foreach ($this->pdo->query("SELECT * FROM price_items WHERE match_state = 'new'")->fetchAll() as $item) {
            $this->match($item);
        }
        $this->readPrices();
        $this->settings->update(['lastCheckAt' => date('c')]);
        $items = $this->tracked();

        return [
            'items' => count($items),
            'matched' => count(array_filter($items, static fn (array $i): bool => in_array($i['match_state'], ['auto', 'manual'], true))),
            'pending' => count(array_filter($items, static fn (array $i): bool => $i['match_state'] === 'pending')),
            'deals' => count(array_filter($items, static fn (array $i): bool => (bool) $i['deal'])),
        ];
    }

    /**
     * Czy pora na sprawdzenie (zadanie w tle): stałe godziny liczone od północy co interwał (przy 6 h: 0, 6, 12, 18),
     * żeby pora sprawdzania – i raportu okazji – nie przesuwała się z dnia na dzień.
     */
    public function due(?\DateTimeImmutable $now = null): bool
    {
        $s = $this->settings->get();

        return $s['lastCheckAt'] === null
            || strtotime($s['lastCheckAt']) < PriceSettings::slotStart($now ?? new \DateTimeImmutable, $s['interval'])->getTimestamp();
    }

    /** Ręczne dopasowanie: wybrana propozycja albo „nie ma w sklepach” ($itadId = null) */
    public function choose(int $itemId, ?string $itadId, ?string $title): void
    {
        $this->pdo->prepare(
            'UPDATE price_items SET itad_id = ?, itad_title = ?, match_state = ?, candidates = NULL, deal = 0, deal_since = NULL,'
            .' best_cents = NULL, best_regular_cents = NULL, best_cut = NULL, best_shop_id = NULL, best_url = NULL, offers = NULL'
            .' WHERE id = ?',
        )->execute([$itadId, $title, $itadId === null ? 'none' : 'manual', $itemId]);
        if ($itadId !== null) {
            $this->readPrices([$itemId]);
        }
    }

    /** Ponowne szukanie (np. po zmianie tytułu) */
    public function rematch(int $itemId): void
    {
        $this->pdo->prepare("UPDATE price_items SET match_state = 'new', itad_id = NULL WHERE id = ?")->execute([$itemId]);
        $stmt = $this->pdo->prepare('SELECT * FROM price_items WHERE id = ?');
        $stmt->execute([$itemId]);
        $this->match($stmt->fetch());
        $this->readPrices([$itemId]);
    }

    /** Próg okazji gry/DLC: null = domyślny */
    public function setThreshold(int $itemId, ?string $rule, ?int $value): void
    {
        if ($rule !== null && ! in_array($rule, PriceSettings::RULES, true)) {
            throw new ValidationError('Nieprawidłowy próg');
        }
        $this->pdo->prepare('UPDATE price_items SET threshold_rule = ?, threshold_value = ? WHERE id = ?')->execute([$rule, $value, $itemId]);
        $this->evaluate([$itemId]);
    }

    /** @return list<array<string, mixed>> pozycje do śledzenia (gry i DLC „Do kupienia”) z danymi do strony Ceny */
    public function list(): array
    {
        $settings = $this->settings->get();
        $shops = $this->pdo->query('SELECT id, name FROM shops')->fetchAll(PDO::FETCH_KEY_PAIR);
        $out = [];
        foreach ($this->tracked() as $i) {
            $rule = $i['threshold_rule'] ?? $settings['rule'];
            $out[] = [
                'id' => (int) $i['id'],
                'gameId' => (int) $i['owner_id'],
                'dlcId' => $i['dlc_id'] !== null ? (int) $i['dlc_id'] : null,
                'title' => $i['title'],
                'gameTitle' => $i['dlc_id'] !== null ? $i['game_title'] : null,
                'priority' => $i['priority'],
                'match' => $i['match_state'],
                'itadTitle' => $i['itad_title'],
                'candidates' => json_decode((string) $i['candidates'], true) ?: [],
                'best' => $i['best_cents'] !== null ? $i['best_cents'] / 100 : null,
                'regular' => $i['best_regular_cents'] !== null ? $i['best_regular_cents'] / 100 : null,
                'cut' => $i['best_cut'] !== null ? (int) $i['best_cut'] : null,
                'shop' => $i['best_shop_id'] !== null ? ($shops[$i['best_shop_id']] ?? null) : null,
                'url' => $i['best_url'],
                'voucher' => $i['best_voucher'],
                'offers' => json_decode((string) $i['offers'], true) ?: [],
                'bundles' => json_decode((string) $i['bundles'], true) ?: [],
                'historyLow' => $i['history_low_cents'] !== null ? $i['history_low_cents'] / 100 : null,
                'historyLowShop' => $i['history_low_shop'],
                'rule' => $rule,
                'ruleCustom' => $i['threshold_rule'] !== null,
                'cutThreshold' => $rule === 'pct' ? (int) ($i['threshold_rule'] !== null ? $i['threshold_value'] : $settings['cut']) : null,
                'amountThreshold' => $rule === 'amt' && $i['threshold_value'] !== null ? $i['threshold_value'] / 100 : null,
                'deal' => (bool) $i['deal'],
                'dealSince' => $i['deal_since'],
                'checkedAt' => $i['checked_at'],
                'enebaCheckedAt' => $i['eneba_checked_at'],
            ];
        }

        return $out;
    }

    /** Zakładamy pozycje dla gier i DLC „Do kupienia” (pozycje innych statusów zostają, ale nie są sprawdzane) */
    private function syncItems(): void
    {
        $this->pdo->exec(
            Sql::insertIgnore($this->pdo)." INTO price_items (game_id) SELECT id FROM games WHERE status = 'do_kupienia'",
        );
        $this->pdo->exec(
            Sql::insertIgnore($this->pdo)." INTO price_items (dlc_id) SELECT id FROM dlcs WHERE status = 'do_kupienia' AND hidden = 0",
        );
    }

    /** @return list<array<string, mixed>> */
    private function tracked(): array
    {
        return $this->pdo->query(
            'SELECT p.*, COALESCE(g.id, dg.id) AS owner_id, COALESCE(g.title, d.title) AS title, dg.title AS game_title,'
            .' COALESCE(g.priority, dg.priority) AS priority, g.steam_app_id'
            .' FROM price_items p'
            .' LEFT JOIN games g ON g.id = p.game_id'
            .' LEFT JOIN dlcs d ON d.id = p.dlc_id'
            .' LEFT JOIN games dg ON dg.id = d.game_id'
            ." WHERE (g.status = 'do_kupienia') OR (d.status = 'do_kupienia' AND d.hidden = 0)",
        )->fetchAll();
    }

    /** @param array<string, mixed> $item */
    private function match(array $item): void
    {
        [$title, $steamAppId, $dlc, $year] = $this->identity($item);
        $state = 'pending';
        $chosen = null;
        $candidates = [];
        if ($steamAppId !== null) {
            $found = $this->itad->lookup($steamAppId, null);
            if ($found['found'] ?? false) {
                $chosen = $found['game'];
                $state = 'auto';
            }
        }
        if ($chosen === null) {
            $showEditions = $this->settings->get()['showEditions'];
            $wanted = $dlc ? ['dlc', 'package'] : ['game'];
            $editions = [];
            foreach ($this->itad->search($title, 10) as $c) {
                if (preg_match(self::JUNK, $c['title']) || (! in_array($c['type'] ?? 'game', $wanted, true) && $c['type'] !== null)) {
                    continue;
                }
                $edition = preg_match(self::EDITIONS, $c['title']) && ! preg_match(self::EDITIONS, $title);
                if ($edition && ! $showEditions) {
                    $editions[] = ['id' => $c['id'], 'title' => $c['title']];

                    continue;
                }
                $candidates[] = ['id' => $c['id'], 'title' => $c['title']];
            }
            if ($candidates === []) {
                $candidates = $editions;
            }
            $exact = array_values(array_filter(
                $candidates,
                static fn (array $c): bool => self::normalize(self::withoutYear($c['title'])) === self::normalize($title),
            ));
            if (count($exact) > 1 && $year !== null) {
                $exact = array_values(array_filter($exact, static fn (array $c): bool => str_contains($c['title'], "($year)")));
            }
            if (count($exact) === 1) {
                $chosen = $exact[0];
                $state = 'auto';
            } elseif ($candidates === []) {
                $state = 'pending';
            }
        }
        $this->pdo->prepare('UPDATE price_items SET itad_id = ?, itad_title = ?, match_state = ?, candidates = ? WHERE id = ?')->execute([
            $chosen['id'] ?? null,
            $chosen['title'] ?? null,
            $state,
            $state === 'pending' ? json_encode(array_slice($candidates, 0, 6), JSON_UNESCAPED_UNICODE) : null,
            $item['id'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{0: string, 1: ?int, 2: bool, 3: ?string} tytuł do szukania, Steam appid, czy DLC, rok premiery
     */
    private function identity(array $item): array
    {
        if ($item['dlc_id'] !== null) {
            $stmt = $this->pdo->prepare('SELECT d.title, g.title AS game FROM dlcs d JOIN games g ON g.id = d.game_id WHERE d.id = ?');
            $stmt->execute([$item['dlc_id']]);
            $row = $stmt->fetch();
            $title = str_starts_with(mb_strtolower($row['title']), mb_strtolower($row['game'])) ? $row['title'] : "{$row['game']}: {$row['title']}";

            return [$title, null, true, null];
        }
        $stmt = $this->pdo->prepare('SELECT title, steam_app_id, release_date FROM games WHERE id = ?');
        $stmt->execute([$item['game_id']]);
        $row = $stmt->fetch();
        $year = preg_match('/^\d{4}/', (string) $row['release_date'], $m) ? $m[0] : null;

        return [$row['title'], is_numeric($row['steam_app_id']) ? (int) $row['steam_app_id'] : null, false, $year];
    }

    /** Tytuł do porównań: małe litery, bez znaków diakrytycznych i interpunkcji, cyfry rzymskie jako arabskie */
    private static function normalize(string $title): string
    {
        $t = mb_strtolower(trim($title));
        $t = strtr($t, ['ł' => 'l', '&' => ' and ', '’' => "'", 'ö' => 'o', 'é' => 'e', 'ä' => 'a', 'ü' => 'u']);
        $t = (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t);
        $t = (string) preg_replace('/[^a-z0-9]+/', ' ', str_replace("'", '', $t));
        $t = (string) preg_replace('/^the /', '', trim($t));
        $t = strtr(" {$t} ", [' ii ' => ' 2 ', ' iii ' => ' 3 ', ' iv ' => ' 4 ', ' v ' => ' 5 ', ' viii ' => ' 8 ', ' marvels ' => ' ']);

        return trim($t);
    }

    /** „Layers of Fear (2023)” → „Layers of Fear” */
    private static function withoutYear(string $title): string
    {
        return (string) preg_replace('/\s*\((19|20)\d{2}\)$/', '', $title);
    }

    /**
     * Odczyt cen: IsThereAnyDeal (dopasowane pozycje), Eneba (szukanie po tytule) i aktywne paczki (bundle).
     * Błąd jednego źródła nie przerywa pozostałych; zapisuje się przy sklepie.
     *
     * @param  list<int>|null  $itemIds
     */
    private function readPrices(?array $itemIds = null): void
    {
        $settings = $this->settings->get();
        $enabled = $this->pdo->query('SELECT id, source FROM shops WHERE enabled = 1')->fetchAll(PDO::FETCH_KEY_PAIR);
        $shopIds = array_map('intval', array_keys(array_filter($enabled, static fn (string $src): bool => $src === 'itad')));
        if ($settings['skipKeyshops']) {
            $shopIds = array_values(array_diff($shopIds, self::KEYSHOPS));
        }
        $items = array_values(array_filter(
            $this->tracked(),
            static fn (array $i): bool => $itemIds === null || in_array((int) $i['id'], $itemIds, true),
        ));
        $now = date('c');
        $offers = [];
        $lows = [];
        $bundles = [];

        $byItad = [];
        foreach ($items as $i) {
            if ($i['itad_id'] !== null) {
                $byItad[$i['itad_id']][] = (int) $i['id'];
            }
        }
        $itadError = null;
        try {
            foreach (array_chunk(array_keys($byItad), self::CHUNK) as $chunk) {
                foreach ($this->itad->prices($chunk, $shopIds) as $r) {
                    foreach ($byItad[$r['id']] ?? [] as $itemId) {
                        $offers[$itemId] = $this->itadOffers($r, $shopIds);
                        $low = $r['historyLow']['all'] ?? null;
                        $lows[$itemId] = $low !== null ? (int) round($low['amount'] * 100) : null;
                    }
                }
            }
            foreach ($byItad as $itadId => $ids) {
                $found = $this->itadBundles((string) $itadId);
                foreach ($ids as $itemId) {
                    $bundles[$itemId] = $found;
                }
            }
        } catch (PriceSourceUnavailable $e) {
            $itadError = $e->getMessage();
        }
        $this->pdo->prepare("UPDATE shops SET last_checked_at = COALESCE(?, last_checked_at), last_error = ? WHERE enabled = 1 AND source = 'itad'")
            ->execute([$itadError === null ? $now : null, $itadError]);

        if (isset($enabled[EnebaClient::SHOP_ID])) {
            $this->enebaBatch($items);
            $items = array_values(array_filter(
                $this->tracked(),
                static fn (array $i): bool => $itemIds === null || in_array((int) $i['id'], $itemIds, true),
            ));
            foreach ($items as $i) {
                $stored = json_decode((string) $i['eneba_offer'], true);
                if (is_array($stored)) {
                    $offers[(int) $i['id']][] = $stored;
                }
            }
        }
        if ($itadError !== null) {
            throw new PriceSourceUnavailable($itadError);
        }
        foreach ($items as $i) {
            $itemId = (int) $i['id'];
            $this->store($itemId, $offers[$itemId] ?? [], $lows[$itemId] ?? $i['history_low_cents'], $bundles[$itemId] ?? [], $now);
        }
        $this->evaluate($itemIds);
    }

    /**
     * Kolejna partia Eneby między pełnymi sprawdzeniami (zadanie w tle co 15 min): nowa oferta Eneby
     * podmienia poprzednią w zapisanych ofertach, reszta (IsThereAnyDeal, paczki) zostaje.
     */
    public function refreshEneba(): int
    {
        $enabled = (bool) $this->pdo->query('SELECT enabled FROM shops WHERE id = '.EnebaClient::SHOP_ID)->fetchColumn();
        $items = array_values(array_filter($this->tracked(), static fn (array $i): bool => $i['checked_at'] !== null));
        if (! $enabled || $items === []) {
            return 0;
        }
        $checked = $this->enebaBatch($items);
        $now = date('c');
        foreach ($this->tracked() as $i) {
            if (! in_array((int) $i['id'], $checked, true)) {
                continue;
            }
            $offers = array_values(array_filter(
                json_decode((string) $i['offers'], true) ?: [],
                static fn (array $o): bool => $o['shopId'] !== EnebaClient::SHOP_ID,
            ));
            $stored = json_decode((string) $i['eneba_offer'], true);
            if (is_array($stored)) {
                $offers[] = $stored;
            }
            $this->store((int) $i['id'], $offers, $i['history_low_cents'] !== null ? (int) $i['history_low_cents'] : null,
                json_decode((string) $i['bundles'], true) ?: [], $now);
        }
        $this->evaluate($checked);

        return count($checked);
    }

    /**
     * Partia Eneby: pozycje najdawniej sprawdzane; po blokadzie (429) przerywa i zapisuje błąd przy sklepie.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<int> sprawdzone pozycje
     */
    private function enebaBatch(array $items): array
    {
        usort($items, static fn (array $a, array $b): int => (string) $a['eneba_checked_at'] <=> (string) $b['eneba_checked_at']);
        $save = $this->pdo->prepare('UPDATE price_items SET eneba_offer = ?, eneba_checked_at = ? WHERE id = ?');
        $now = date('c');
        $error = null;
        $checked = [];
        foreach (array_slice($items, 0, self::ENEBA_BATCH) as $n => $i) {
            try {
                if ($n > 0) {
                    usleep(self::ENEBA_PAUSE_US);
                }
                $found = $this->enebaOffer($i);
            } catch (PriceSourceUnavailable $e) {
                $error = $e->getMessage();
                break;
            }
            $save->execute([$found !== null ? json_encode($found, JSON_UNESCAPED_UNICODE) : null, $now, $i['id']]);
            $checked[] = (int) $i['id'];
        }
        $this->pdo->prepare('UPDATE shops SET last_checked_at = COALESCE(?, last_checked_at), last_error = ? WHERE id = ?')
            ->execute([$checked !== [] ? $now : null, $error, EnebaClient::SHOP_ID]);

        return $checked;
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  list<int>  $shopIds
     * @return list<array<string, mixed>>
     */
    private function itadOffers(array $result, array $shopIds): array
    {
        $offers = [];
        foreach ($result['deals'] ?? [] as $d) {
            $windows = array_filter($d['platforms'] ?? [], static fn (array $p): bool => ($p['id'] ?? null) === 1);
            if (! in_array($d['shop']['id'], $shopIds, true) || ($d['platforms'] !== [] && $windows === []) || preg_match(self::JUNK, (string) $d['url'])) {
                continue;
            }
            $offers[] = [
                'shopId' => $d['shop']['id'], 'shop' => $d['shop']['name'], 'price' => $d['price']['amount'],
                'regular' => $d['regular']['amount'], 'cut' => $d['cut'], 'url' => $d['url'], 'voucher' => $d['voucher'],
            ];
        }

        return $offers;
    }

    /** @return list<array{title: string, shop: string, price: ?float, url: string, expiry: ?string}> aktywne paczki z grą */
    private function itadBundles(string $itadId): array
    {
        $out = [];
        foreach ($this->itad->bundles($itadId) as $b) {
            $price = null;
            foreach ($b['tiers'] ?? [] as $tier) {
                $has = in_array($itadId, array_column($tier['games'] ?? [], 'id'), true);
                if ($has && isset($tier['price']['amount']) && ($price === null || $tier['price']['amount'] < $price)) {
                    $price = (float) $tier['price']['amount'];
                }
            }
            $out[] = ['title' => $b['title'], 'shop' => $b['page']['name'] ?? '', 'price' => $price, 'url' => $b['url'], 'expiry' => $b['expiry']];
        }

        return $out;
    }

    /**
     * Najtańszy klucz na Enebie pasujący tytułem (gra, albo wybrana w dopasowaniu edycja).
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function enebaOffer(array $item): ?array
    {
        [$title, , $dlc] = $this->identity($item);
        $targets = array_unique(array_filter([
            self::normalize($title),
            $item['itad_title'] !== null ? self::normalize(self::withoutYear((string) $item['itad_title'])) : null,
        ]));
        $best = null;
        foreach ($this->eneba->search($title) as $o) {
            $name = self::normalize((string) preg_replace('/\s*\((DLC|Gold Edition)\)/i', '', $o['title']));
            if ($o['dlc'] !== $dlc || ! in_array($name, $targets, true)) {
                continue;
            }
            if ($best === null || $o['price'] < $best['price']) {
                $best = $o;
            }
        }

        return $best === null ? null : [
            'shopId' => EnebaClient::SHOP_ID, 'shop' => 'Eneba', 'price' => $best['price'], 'regular' => $best['regular'] ?? $best['price'],
            'cut' => $best['cut'], 'url' => $best['url'], 'voucher' => null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $offers
     * @param  list<array<string, mixed>>  $bundles
     */
    private function store(int $itemId, array $offers, ?int $historyLowCents, array $bundles, string $now): void
    {
        usort($offers, static fn (array $a, array $b): int => $a['price'] <=> $b['price']);
        $history = $this->pdo->prepare(
            'INSERT INTO price_history (item_id, shop_id, price_cents, regular_cents, cut, checked_at) VALUES (?, ?, ?, ?, ?, ?)',
        );
        foreach ($offers as $o) {
            $history->execute([$itemId, $o['shopId'], (int) round($o['price'] * 100), (int) round($o['regular'] * 100), $o['cut'], $now]);
        }
        $best = $offers[0] ?? null;
        $this->pdo->prepare(
            'UPDATE price_items SET best_cents = ?, best_regular_cents = ?, best_cut = ?, best_shop_id = ?, best_url = ?, best_voucher = ?,'
            .' offers = ?, bundles = ?, history_low_cents = ?, checked_at = ? WHERE id = ?',
        )->execute([
            $best !== null ? (int) round($best['price'] * 100) : null,
            $best !== null ? (int) round($best['regular'] * 100) : null,
            $best['cut'] ?? null,
            $best['shopId'] ?? null,
            $best['url'] ?? null,
            $best['voucher'] ?? null,
            json_encode($offers, JSON_UNESCAPED_UNICODE),
            json_encode($bundles, JSON_UNESCAPED_UNICODE),
            $historyLowCents,
            $now,
            $itemId,
        ]);
    }

    /** @param list<int>|null $itemIds */
    private function evaluate(?array $itemIds = null): void
    {
        $settings = $this->settings->get();
        $update = $this->pdo->prepare('UPDATE price_items SET deal = ?, deal_since = ?, deal_seen_at = ? WHERE id = ?');
        $now = date('c');
        foreach ($this->tracked() as $i) {
            if ($itemIds !== null && ! in_array((int) $i['id'], $itemIds, true)) {
                continue;
            }
            $deal = self::isDeal($i, $settings);
            $update->execute([$deal ? 1 : 0, $deal ? ($i['deal_since'] ?? $now) : null, $deal ? $now : $i['deal_seen_at'], $i['id']]);
        }
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $settings
     */
    public static function isDeal(array $item, array $settings): bool
    {
        if ($item['best_cents'] === null) {
            return false;
        }
        $rule = $item['threshold_rule'] ?? $settings['rule'];

        return match ($rule) {
            'pct' => (int) $item['best_cut'] >= (int) ($item['threshold_rule'] !== null ? $item['threshold_value'] : $settings['cut']),
            'low' => $item['history_low_cents'] !== null && (int) $item['best_cents'] <= (int) $item['history_low_cents'],
            'amt' => $item['threshold_value'] !== null && (int) $item['best_cents'] <= (int) $item['threshold_value'],
            default => false,
        };
    }
}
