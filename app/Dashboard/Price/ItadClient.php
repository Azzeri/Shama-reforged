<?php

declare(strict_types=1);

namespace App\Dashboard\Price;

/**
 * Klient API IsThereAnyDeal (https://docs.isthereanydeal.com). Ceny w PLN, region Polska.
 * Klucz w .env (ITAD_API_KEY); lista sklepów nie wymaga klucza.
 */
final readonly class ItadClient
{
    private const BASE = 'https://api.isthereanydeal.com';

    public const COUNTRY = 'PL';

    public const STEAM = 61;

    public function __construct(private ?string $key) {}

    public function configured(): bool
    {
        return $this->key !== null && $this->key !== '';
    }

    /** @return list<array{id: int, title: string, games: int}> */
    public function shops(): array
    {
        return $this->call('GET', '/service/shops/v1', ['country' => self::COUNTRY], null, false);
    }

    /** @return array{found: bool, game?: array<string, mixed>} */
    public function lookup(?int $steamAppId, ?string $title): array
    {
        return $this->call('GET', '/games/lookup/v1', array_filter(['appid' => $steamAppId, 'title' => $title]));
    }

    /** @return list<array<string, mixed>> */
    public function search(string $title, int $results = 8): array
    {
        return $this->call('GET', '/games/search/v1', ['title' => $title, 'results' => $results]);
    }

    /**
     * @param  list<string>  $ids  identyfikatory gier ITAD (do 200)
     * @param  list<int>  $shops
     * @return list<array<string, mixed>>
     */
    public function prices(array $ids, array $shops): array
    {
        if ($ids === [] || $shops === []) {
            return [];
        }

        return $this->call('POST', '/games/prices/v3', [
            'country' => self::COUNTRY, 'vouchers' => 'true', 'shops' => implode(',', $shops),
        ], $ids);
    }

    /** @return list<array<string, mixed>> aktywne paczki (bundle) z grą */
    public function bundles(string $id): array
    {
        return $this->call('GET', '/games/bundles/v2', ['id' => $id, 'country' => self::COUNTRY]);
    }

    /**
     * @param  array<string, scalar>  $query
     */
    private function call(string $method, string $path, array $query, mixed $body = null, bool $needsKey = true): mixed
    {
        if ($needsKey && ! $this->configured()) {
            throw new PriceSourceUnavailable('Brak klucza IsThereAnyDeal (ITAD_API_KEY w .env)');
        }
        $headers = ['Accept: application/json', 'User-Agent: gierki-app/1.0'];
        if ($needsKey) {
            $headers[] = 'ITAD-API-Key: '.$this->key;
        }
        $options = ['method' => $method, 'header' => $headers, 'timeout' => 30, 'ignore_errors' => true];
        if ($body !== null) {
            $options['header'][] = 'Content-Type: application/json';
            $options['content'] = json_encode($body);
        }
        $url = self::BASE.$path.($query ? '?'.http_build_query($query) : '');
        $raw = @file_get_contents($url, false, stream_context_create(['http' => $options]));
        $status = (int) (isset($http_response_header[0]) ? explode(' ', $http_response_header[0])[1] ?? 0 : 0);
        if ($raw === false || $status >= 400 || $status === 0) {
            $message = is_string($raw) ? (json_decode($raw, true)['reason_phrase'] ?? json_decode($raw, true)['details'] ?? '') : '';
            throw new PriceSourceUnavailable(sprintf('IsThereAnyDeal: błąd %d %s', $status, is_string($message) ? $message : ''));
        }

        return json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
    }
}
