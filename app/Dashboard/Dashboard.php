<?php

declare(strict_types=1);

namespace App\Dashboard;

use App\Dashboard\Dlc\DlcService;
use App\Dashboard\Game\GameRefresh;
use App\Dashboard\Game\GameService;
use App\Dashboard\Game\GenreRepository;
use App\Dashboard\Game\ImageStore;
use App\Dashboard\Game\SequelSuggestions;
use App\Dashboard\Igdb\IgdbClient;
use App\Dashboard\Igdb\IgdbGames;
use App\Dashboard\Mail\Mailer;
use App\Dashboard\Price\DealReportService;
use App\Dashboard\Price\ItadClient;
use App\Dashboard\Price\PriceService;
use App\Dashboard\Price\PriceSettings;
use App\Dashboard\Recommend\Recommendations;
use App\Dashboard\Savings\SavingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;

/**
 * Builds the services moved from the personal-dashboard app. They work on a plain
 * PDO handle, so this is the one place that connects them to the app's database
 * and configuration; screens and commands take everything from here.
 *
 * @author Mariusz Waloszczyk
 */
final class Dashboard
{
    public static function pdo(): PDO
    {
        $pdo = DB::connection()->getPdo();
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        return $pdo;
    }

    public static function today(): string
    {
        return now()->toDateString();
    }

    public static function images(): ImageStore
    {
        $dir = (string) config('dashboard.images_dir');
        File::ensureDirectoryExists($dir);

        return new ImageStore($dir);
    }

    public static function games(): GameService
    {
        return new GameService(self::pdo(), self::images());
    }

    public static function genres(): GenreRepository
    {
        return new GenreRepository(self::pdo());
    }

    public static function settings(): Settings
    {
        return new Settings(self::pdo());
    }

    public static function dlcs(): DlcService
    {
        return new DlcService(self::pdo());
    }

    public static function igdbClient(): IgdbClient
    {
        return new IgdbClient(
            self::pdo(),
            config('dashboard.igdb_client_id'),
            config('dashboard.igdb_client_secret'),
        );
    }

    public static function igdb(): IgdbGames
    {
        return new IgdbGames(self::igdbClient());
    }

    public static function refresh(): GameRefresh
    {
        return new GameRefresh(self::pdo(), self::games(), self::igdb(), self::dlcs());
    }

    public static function sequels(): SequelSuggestions
    {
        return new SequelSuggestions(self::pdo(), self::igdbClient());
    }

    public static function itad(): ItadClient
    {
        return new ItadClient(config('dashboard.itad_api_key'));
    }

    public static function priceSettings(): PriceSettings
    {
        return new PriceSettings(self::pdo());
    }

    public static function prices(): PriceService
    {
        return new PriceService(self::pdo(), self::itad(), self::priceSettings());
    }

    public static function dealReports(): DealReportService
    {
        return new DealReportService(
            self::pdo(),
            self::priceSettings(),
            new Mailer(config('dashboard.mail_to')),
            route('prices.index'),
        );
    }

    public static function recommendations(): Recommendations
    {
        return new Recommendations(self::pdo(), self::igdbClient());
    }

    public static function savings(): SavingsService
    {
        return new SavingsService(self::pdo());
    }

    public static function setting(string $name): ?string
    {
        $statement = self::pdo()->prepare('SELECT value FROM dashboard_settings WHERE name = ?');
        $statement->execute([$name]);
        $value = $statement->fetchColumn();

        return $value === false ? null : (string) $value;
    }

    public static function putSetting(string $name, string $value): void
    {
        self::pdo()->prepare('REPLACE INTO dashboard_settings (name, value) VALUES (?, ?)')->execute([$name, $value]);
    }
}
