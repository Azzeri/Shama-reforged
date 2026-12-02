<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Writes the maintenance page (errors/503 view) as static HTML, so nginx can
 * show it while PHP-FPM is down during a deploy (502/504 instead of an error).
 *
 * @author Mariusz Waloszczyk
 */
#[Signature('maintenance:page {--path= : Where to write it (default: public/maintenance.html)}')]
#[Description('Write the maintenance page as static HTML for nginx')]
final class WriteMaintenancePage extends Command
{
    public const DEFAULT_FILE = 'maintenance.html';

    public function handle(): int
    {
        $path = $this->option('path') ?: public_path(self::DEFAULT_FILE);

        File::put($path, view('errors.503')->render());

        $this->line("Maintenance page written to {$path}");

        return self::SUCCESS;
    }
}
