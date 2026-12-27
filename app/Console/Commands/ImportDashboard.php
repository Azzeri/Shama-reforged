<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PDO;

/**
 * Copies the data of the old personal-dashboard app (its SQLite file and the
 * folder with game images) into this app's database. Everything already in the
 * target tables is replaced.
 *
 * @author Mariusz Waloszczyk
 */
#[Signature(
    'dashboard:import {sqlite : Path to dashboard.sqlite} {--images= : Folder with the game images}'
    .' {--force : Replace the current data without asking}'
)]
#[Description('Import games, prices, recommendations and savings from the personal-dashboard SQLite file')]
final class ImportDashboard extends Command
{
    private const TABLES = [
        'games', 'genres', 'game_genres', 'dlcs', 'api_changes', 'shops', 'price_items', 'price_history',
        'deal_reports', 'savings_goals', 'savings_entries', 'recommendations', 'recommendation_dismissed',
        'sequel_suggestion_rejected',
    ];

    private const SETTINGS_TABLE = 'dashboard_settings';

    public function handle(): int
    {
        $file = (string) $this->argument('sqlite');

        if (! is_file($file)) {
            $this->error('No such file: '.$file);

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('Replace the games and savings data in this app?')) {
            return self::FAILURE;
        }

        $source = new PDO('sqlite:'.$file, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        Schema::disableForeignKeyConstraints();

        try {
            foreach (array_reverse(self::TABLES) as $table) {
                DB::table($table)->delete();
            }
            DB::table(self::SETTINGS_TABLE)->delete();

            foreach (self::TABLES as $table) {
                $rows = $source->query('SELECT * FROM '.$table)->fetchAll();
                foreach (array_chunk($rows, 200) as $chunk) {
                    DB::table($table)->insert($chunk);
                }
                $this->line(sprintf('%-28s %d', $table, count($rows)));
            }

            $settings = array_map(
                fn (array $row) => ['name' => $row['key'], 'value' => $row['value']],
                $source->query('SELECT key, value FROM settings')->fetchAll(),
            );
            DB::table(self::SETTINGS_TABLE)->insert($settings);
            $this->line(sprintf('%-28s %d', self::SETTINGS_TABLE, count($settings)));
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $images = $this->option('images');

        if ($images !== null) {
            if (! is_dir($images)) {
                $this->error('No such folder: '.$images);

                return self::FAILURE;
            }

            $target = (string) config('dashboard.images_dir');
            File::ensureDirectoryExists($target);
            File::copyDirectory($images, $target);
            $this->line(sprintf('%-28s %d', 'images', count(File::files($target))));
        }

        return self::SUCCESS;
    }
}
