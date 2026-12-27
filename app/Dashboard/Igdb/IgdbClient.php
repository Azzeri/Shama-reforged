<?php

declare(strict_types=1);

namespace App\Dashboard\Igdb;

use PDO;

/** Zapytania do IGDB v4 (token aplikacji z Twitcha, trzymany w tabeli settings do wygaśnięcia) */
final readonly class IgdbClient
{
    private const TOKEN_KEY = 'igdb_token';

    public function __construct(private PDO $pdo, private ?string $clientId, private ?string $clientSecret) {}

    public function isConfigured(): bool
    {
        return (string) $this->clientId !== '' && (string) $this->clientSecret !== '';
    }

    /** @return list<array<string, mixed>> */
    public function query(string $endpoint, string $body): array
    {
        if (! $this->isConfigured()) {
            throw new IgdbUnavailable('Brak kluczy IGDB w .env (IGDB_CLIENT_ID, IGDB_CLIENT_SECRET)');
        }
        [$code, $response] = $this->post('https://api.igdb.com/v4/'.$endpoint, $body, [
            'Client-ID: '.$this->clientId,
            'Authorization: Bearer '.$this->token(),
            'Accept: application/json',
        ]);
        if ($code === 401) {
            $this->pdo->prepare('DELETE FROM dashboard_settings WHERE name = ?')->execute([self::TOKEN_KEY]);
            throw new IgdbUnavailable('IGDB odrzuciło token – spróbuj ponownie');
        }
        if ($code !== 200) {
            throw new IgdbUnavailable("IGDB odpowiedziało kodem {$code}");
        }

        return json_decode($response, true, flags: JSON_THROW_ON_ERROR);
    }

    private function token(): string
    {
        $stmt = $this->pdo->prepare('SELECT value FROM dashboard_settings WHERE name = ?');
        $stmt->execute([self::TOKEN_KEY]);
        $saved = json_decode((string) $stmt->fetchColumn(), true);
        if (is_array($saved) && $saved['expires'] > time() + 600) {
            return $saved['token'];
        }
        [$code, $response] = $this->post('https://id.twitch.tv/oauth2/token', http_build_query([
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'grant_type' => 'client_credentials',
        ]), ['Content-Type: application/x-www-form-urlencoded']);
        $data = json_decode($response, true);
        if ($code !== 200 || ! isset($data['access_token'])) {
            throw new IgdbUnavailable('Twitch nie wydał tokenu IGDB – sprawdź klucze w .env');
        }
        $this->pdo->prepare('REPLACE INTO dashboard_settings (name, value) VALUES (?, ?)')->execute([
            self::TOKEN_KEY,
            json_encode(['token' => $data['access_token'], 'expires' => time() + (int) $data['expires_in']]),
        ]);

        return $data['access_token'];
    }

    /**
     * @param  list<string>  $headers
     * @return array{int, string}
     */
    private function post(string $url, string $body, array $headers): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
        ]);
        $response = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($response === false) {
            throw new IgdbUnavailable('Brak połączenia z IGDB: '.curl_error($ch));
        }

        return [$code, (string) $response];
    }
}
