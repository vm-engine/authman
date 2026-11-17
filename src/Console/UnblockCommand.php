<?php

declare(strict_types=1);

namespace VmEngine\Authman\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Support\Lockout;

final class UnblockCommand extends Command
{
    protected $signature = 'authman:unblock
        {--ip= : IP address to unblock}
        {--user= : Email, username or id of the account to unlock}';

    protected $description = 'Lift an IP block or an account lockout';

    public function handle(Lockout $lockout): int
    {
        $ip = (string) $this->option('ip');
        $login = (string) $this->option('user');

        if ($ip === '' && $login === '') {
            $this->error('Pass --ip or --user.');

            return self::FAILURE;
        }

        if ($ip !== '') {
            $lockout->unblockIp($ip)
                ? $this->info("Unblocked {$ip}.")
                : $this->line("{$ip} was not blocked.");
        }

        if ($login === '') {
            return self::SUCCESS;
        }

        /** @var class-string<Model> $model */
        $model = config('auth.providers.users.model');
        $query = $model::query()->where('email', $login)->orWhere('username', $login);

        if (ctype_digit($login)) {
            $query->orWhere((new $model)->getKeyName(), (int) $login);
        }

        $user = $query->first();

        if (! $user instanceof AuthmanUser) {
            $this->error("No account matches \"{$login}\".");

            return self::FAILURE;
        }

        $lockout->clearLogin($user, $login);
        $this->info("Unlocked {$login}.");

        return self::SUCCESS;
    }
}
