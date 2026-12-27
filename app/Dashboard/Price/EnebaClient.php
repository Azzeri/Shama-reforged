<?php

declare(strict_types=1);

namespace App\Dashboard\Price;

/**
 * Odczyt wyników wyszukiwania Eneby (publiczna strona, dane wyszukiwarki osadzone w HTML).
 * Eneba to marketplace z kluczami – bierzemy tylko klucze na PC działające w Polsce, bez kont, giftów i „random”.
 */
final readonly class EnebaClient
{
    public const SHOP_ID = 1000;

    private const URL = 'https://www.eneba.com/pl/store/all?text=';

    private const PC_DRM = ['steam', 'gog', 'epic', 'origin', 'ea', 'ea-app', 'uplay', 'ubisoft', 'ubisoft-connect', 'rockstar', 'battle-net'];

    private const REGIONS = ['global', 'europe', 'emea', 'poland'];

    private const JUNK = '/\b(account|konto|gift|random|mystery|bundle of|soundtrack|ost|artbook|offline|shared)\b/i';

    /**
     * @return list<array{title: string, name: string, price: float, regular: ?float, cut: int, url: string, dlc: bool}>
     */
    public function search(string $query): array
    {
        $context = stream_context_create(['http' => [
            'header' => ['User-Agent: Mozilla/5.0 (X11; Linux x86_64) gierki-app/1.0', 'Accept-Language: pl-PL'],
            'timeout' => 30,
            'ignore_errors' => true,
        ]]);
        $html = @file_get_contents(self::URL.rawurlencode($query), false, $context);
        if ($html === false || ! preg_match('#<script id="__ALGOLIA_STATE__"[^>]*>(.*?)</script>#s', $html, $m)) {
            throw new PriceSourceUnavailable('Eneba: strona nie odpowiada albo zmieniła układ');
        }
        $state = json_decode($m[1], true);
        $hits = [];
        foreach ($state['responses'] ?? [] as $response) {
            foreach ($response['results'] ?? [] as $result) {
                array_push($hits, ...($result['hits'] ?? []));
            }
        }
        $offers = [];
        foreach ($hits as $h) {
            $tr = $h['translations']['pl_PL'] ?? $h['translations']['en_US'] ?? [];
            $name = (string) ($tr['name'] ?? $h['translations']['en_US']['name'] ?? '');
            $price = $h['lowestPrice']['PLN'] ?? 0;
            $regions = $h['productRegions'] ?? [];
            if ($name === '' || $price <= 0 || ! ($h['stockAvailable'] ?? false) || preg_match(self::JUNK, $name)
                || ! in_array($h['productType'] ?? '', ['game', 'dlc'], true)
                || ! in_array($h['drmName'] ?? '', self::PC_DRM, true)
                || array_diff($regions, self::REGIONS) !== [] || $regions === []) {
                continue;
            }
            $regular = $h['msrp']['PLN'] ?? null;
            $regular = $regular !== null && $regular > $price ? $regular / 100 : null;
            $offers[] = [
                'title' => self::stripSuffix($name),
                'name' => $name,
                'price' => $price / 100,
                'regular' => $regular,
                'cut' => $regular !== null ? (int) round((1 - $price / 100 / $regular) * 100) : 0,
                'url' => 'https://www.eneba.com/pl/'.$h['slug'],
                'dlc' => $h['productType'] === 'dlc',
            ];
        }

        return $offers;
    }

    /** „Cronos: The New Dawn Steam (PC) Klucz EUROPE” → „Cronos: The New Dawn” */
    public static function stripSuffix(string $name): string
    {
        $drm = 'Steam|GOG(\.com)?|Epic( Games)?( Store)?|EA App|Origin|Ubisoft( Connect)?|Uplay|Rockstar( Games Launcher)?|Battle\.net';

        return trim((string) preg_replace('/\s+-?\s*('.$drm.')\b.*$|\s+\(PC\).*$/iu', '', $name));
    }
}
