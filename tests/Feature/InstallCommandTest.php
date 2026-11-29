<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use VmEngine\Authman\Console\Patchers\UserModelPatcher;

beforeEach(function (): void {
    $this->sandbox = sys_get_temp_dir().'/authman-install-'.Str::random(8);
    File::copyDirectory(__DIR__.'/../Fixtures/starter-kit', $this->sandbox);
    File::ensureDirectoryExists($this->sandbox.'/config');
    $this->app->setBasePath($this->sandbox);
});

afterEach(fn () => File::deleteDirectory($this->sandbox));

function sandboxFile(string $path): string
{
    return (string) file_get_contents(base_path($path));
}

function assertParses(string $php): void
{
    expect(fn () => token_get_all($php, TOKEN_PARSE))->not->toThrow(ParseError::class);
}

it('wires a starter-kit app with --force', function (): void {
    $this->artisan('authman:install', ['--force' => true])->assertSuccessful();

    $user = sandboxFile('app/Models/User.php');
    expect($user)->toContain('use VmEngine\Authman\Concerns\HasAuthman;')
        ->toContain('use HosseinHezami\PermissionManager\Traits\PermissionTrait;')
        ->toMatch('/class User extends Authenticatable implements [^{]*AuthmanUser/')
        ->toMatch('/use [^;]*HasAuthman, PermissionTrait, SoftDeletes;/')
        ->toContain('use Illuminate\Database\Eloquent\SoftDeletes;');
    assertParses($user);

    $routes = sandboxFile('routes/settings.php');
    expect($routes)->not->toContain("->name('profile.edit')")
        ->not->toContain("->name('security.edit')")
        ->toContain("->name('appearance.edit')");
    assertParses($routes);

    foreach (File::glob(base_path('resources/views/layouts/app/*.blade.php')) as $layout) {
        expect(file_get_contents($layout))->toContain('<x-ui::confirm-dialog />')->toContain('<flux:toast')->toContain('<x-authman::impersonation-banner />');
    }
    expect(sandboxFile('resources/css/app.css'))->toContain('authman/resources/css/authman.css')->toContain('ui-kit/resources/css/ui-kit.css')
        ->and(is_file(base_path('config/authman.php')))->toBeTrue();
    expect(sandboxFile('resources/views/layouts/app/sidebar.blade.php'))->toContain('<x-authman::admin-nav />');
});

it('changes nothing the second time', function (): void {
    $this->artisan('authman:install', ['--force' => true]);
    $before = [sandboxFile('app/Models/User.php'), sandboxFile('routes/settings.php'), sandboxFile('resources/css/app.css'), sandboxFile('resources/views/layouts/app/sidebar.blade.php')];

    $this->artisan('authman:install', ['--force' => true])->assertSuccessful();

    expect([sandboxFile('app/Models/User.php'), sandboxFile('routes/settings.php'), sandboxFile('resources/css/app.css'), sandboxFile('resources/views/layouts/app/sidebar.blade.php')])->toBe($before);
});

it('leaves files alone when the steps are declined', function (): void {
    File::deleteDirectory(base_path('routes'));
    File::deleteDirectory(base_path('resources'));
    $original = sandboxFile('app/Models/User.php');

    $this->artisan('authman:install')
        ->expectsConfirmation('Publish config/authman.php?', 'no')
        ->expectsConfirmation('Add HasAuthman, PermissionTrait and AuthmanUser to app/Models/User.php?', 'no')
        ->assertSuccessful();

    expect(sandboxFile('app/Models/User.php'))->toBe($original);
});

it('warns about Spatie HasRoles', function (): void {
    $user = str_replace('namespace App\Models;', "namespace App\Models;\n\nuse Spatie\\Permission\\Traits\\HasRoles;", sandboxFile('app/Models/User.php'));
    file_put_contents(base_path('app/Models/User.php'), $user);

    $this->artisan('authman:install', ['--force' => true])->expectsOutputToContain('HasRoles')->assertSuccessful();
});

it('patches a user model without traits', function (): void {
    $patched = UserModelPatcher::patch("<?php\n\nnamespace App\\Models;\n\nuse Illuminate\\Foundation\\Auth\\User as Authenticatable;\n\nclass User extends Authenticatable\n{\n}\n");

    expect($patched)->toContain('class User extends Authenticatable implements AuthmanUser')
        ->toContain('use HasAuthman, PermissionTrait;');
    assertParses((string) $patched);
});

it('adds SoftDeletes to a model that already uses HasAuthman, once', function (): void {
    $source = "<?php\n\nnamespace App\\Models;\n\nuse Illuminate\\Foundation\\Auth\\User as Authenticatable;\nuse VmEngine\\Authman\\Concerns\\HasAuthman;\n\nclass User extends Authenticatable\n{\n    use HasAuthman, Notifiable;\n}\n";

    $patched = (string) UserModelPatcher::addSoftDeletes($source);

    expect($patched)->toContain("use VmEngine\\Authman\\Concerns\\HasAuthman;\nuse Illuminate\\Database\\Eloquent\\SoftDeletes;")
        ->toContain('use HasAuthman, Notifiable, SoftDeletes;')
        ->and(UserModelPatcher::addSoftDeletes($patched))->toBe($patched)
        ->and(UserModelPatcher::addSoftDeletes("<?php\n\nclass User\n{\n}\n"))->toBeNull();
    assertParses($patched);
});
