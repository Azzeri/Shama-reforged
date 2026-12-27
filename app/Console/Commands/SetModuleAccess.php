<?php

namespace App\Console\Commands;

use App\Enums\Module;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Sets which modules a user can open, e.g.
 * `php artisan user:modules someone@example.com meals finance` or `--all`.
 *
 * @author Mariusz Waloszczyk
 */
#[Signature(
    'user:modules {email : The e-mail address of the user} {modules?* : Module keys to allow}'
    .' {--all : Allow every module}'
)]
#[Description('Set the modules a user has access to')]
final class SetModuleAccess extends Command
{
    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error('No user with this e-mail address.');

            return self::FAILURE;
        }

        $known = array_column(Module::cases(), 'value');
        $keys = $this->option('all') ? $known : $this->argument('modules');
        $unknown = array_diff($keys, $known);

        if ($keys === [] || $unknown !== []) {
            $this->error('Give module keys from: '.implode(', ', $known).', or --all.');

            return self::FAILURE;
        }

        $user->forceFill(['modules' => array_values(array_unique($keys))])->save();
        $this->info($user->name.': '.implode(', ', $user->modules));

        return self::SUCCESS;
    }
}
