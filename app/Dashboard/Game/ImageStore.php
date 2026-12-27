<?php

declare(strict_types=1);

namespace App\Dashboard\Game;

/** Okładki i grafiki gier w data/images (nazwa pliku z sumą kontrolną, żeby przeglądarka nie trzymała starej) */
final readonly class ImageStore
{
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    private const MAX_BYTES = 10 * 1024 * 1024;

    public function __construct(private string $dir) {}

    public function store(string $tmpFile, string $prefix): string
    {
        $size = filesize($tmpFile);
        if ($size === false || $size > self::MAX_BYTES) {
            throw new ValidationError('Obraz jest za duży (maks. 10 MB)');
        }
        $type = (new \finfo(FILEINFO_MIME_TYPE))->file($tmpFile);
        $ext = self::TYPES[$type] ?? throw new ValidationError('Obsługiwane formaty: JPG, PNG, WebP, GIF');
        $name = sprintf('%s-%s.%s', $prefix, substr((string) sha1_file($tmpFile), 0, 10), $ext);
        if (! copy($tmpFile, $this->dir.'/'.$name)) {
            throw new \RuntimeException('Nie udało się zapisać obrazu');
        }

        return $name;
    }

    /** Pobiera obraz z serwera obrazów IGDB (inne adresy są odrzucane) */
    public function storeFromUrl(string $url, string $prefix): string
    {
        if (! str_starts_with($url, 'https://images.igdb.com/')) {
            throw new ValidationError('Obrazy można pobierać tylko z bazy gier IGDB');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'img');
        $fh = fopen($tmp, 'wb');
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_FILE => $fh, CURLOPT_TIMEOUT => 20, CURLOPT_FAILONERROR => true]);
        $ok = curl_exec($ch);
        fclose($fh);
        try {
            if ($ok === false) {
                throw new ValidationError('Nie udało się pobrać obrazu z bazy gier');
            }

            return $this->store($tmp, $prefix);
        } finally {
            unlink($tmp);
        }
    }

    public function remove(?string $name): void
    {
        if ($name !== null && self::isValidName($name) && is_file($this->dir.'/'.$name)) {
            unlink($this->dir.'/'.$name);
        }
    }

    public function path(string $name): ?string
    {
        return self::isValidName($name) && is_file($this->dir.'/'.$name) ? $this->dir.'/'.$name : null;
    }

    private static function isValidName(string $name): bool
    {
        return (bool) preg_match('/^[a-z0-9-]+\.(jpg|png|webp|gif)$/', $name);
    }
}
