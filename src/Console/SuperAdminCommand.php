<?php

declare(strict_types=1);

namespace VmEngine\Authman\Console;

use HosseinHezami\PermissionManager\Models\Role;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Events\UserRolesChanged;
use VmEngine\Authman\Support\Users;

final class SuperAdminCommand extends Command
{
    protected $signature = 'authman:super-admin
        {email : Email of the user to create or promote}
        {--name= : Name for a new user}
        {--password= : Password for a new user (asked for when omitted)}
        {--force : Allow running in production}';

    protected $description = 'Create a super admin, or promote an existing user to super admin';

    public function handle(): int
    {
        if ($this->laravel->isProduction() && ! $this->option('force')) {
            $this->error('Refusing to run in production without --force.');

            return self::FAILURE;
        }

        $email = (string) $this->argument('email');

        if (Validator::make(['email' => $email], ['email' => ['required', 'email']])->fails()) {
            $this->error("\"{$email}\" is not an email address.");

            return self::FAILURE;
        }

        $slug = (string) config('permission-manager.super_admin.role_slug', 'super-admin');
        $role = Role::query()->firstOrCreate(['slug' => $slug], ['name' => Str::headline($slug), 'is_system' => true]);

        if (! $role->getAttribute('is_system')) {
            $role->forceFill(['is_system' => true])->save();
        }

        /** @var class-string<Model> $model */
        $model = config('auth.providers.users.model');
        $user = $model::query()->where('email', $email)->first();

        if ($user === null) {
            $password = (string) ($this->option('password') ?: $this->secret('Password for the new user'));

            if (mb_strlen($password) < 8) {
                $this->error('The password must be at least 8 characters.');

                return self::FAILURE;
            }

            $user = new $model;
            $user->forceFill([
                'name' => (string) ($this->option('name') ?: 'Super Admin'),
                'email' => $email,
                'password' => Hash::make($password),
                'email_verified_at' => now(),
            ])->save();
            $this->info("Created {$email}.");
        }

        if (! $user instanceof AuthmanUser || ! method_exists($user, 'assignRole')) {
            $this->error($model.' must use HasAuthman and the permission manager\'s PermissionTrait.');

            return self::FAILURE;
        }

        if (! $user->isSuperAdmin()) {
            $before = Users::roleSlugs($user);
            $user->assignRole($slug);
            UserRolesChanged::dispatch($user, $before, Users::roleSlugs($user));
        }

        $this->info("{$email} is a super admin.");

        return self::SUCCESS;
    }
}
