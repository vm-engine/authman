<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->geoDir = sys_get_temp_dir().'/authman-geoip-'.Str::random(8);
    config([
        'authman.geoip.database' => $this->geoDir.'/GeoLite2-Country.mmdb',
        'authman.geoip.account_id' => '123456',
        'authman.geoip.license_key' => 'secret-key',
    ]);
});

afterEach(fn () => File::deleteDirectory($this->geoDir));

/**
 * A database body carrying the marker every MaxMind DB file has.
 */
function fakeMmdb(): string
{
    return "fake-country-data\xAB\xCD\xEFMaxMind.comfake-metadata";
}

/**
 * A tar.gz shaped like MaxMind's download, holding $mmdb (or no database at all).
 */
function geoLiteArchive(?string $mmdb): string
{
    $dir = sys_get_temp_dir().'/authman-tar-'.Str::random(8);
    File::ensureDirectoryExists($dir);
    $tar = new PharData($dir.'/GeoLite2-Country.tar');
    $tar->addFromString('GeoLite2-Country_20261128/COPYRIGHT.txt', 'MaxMind');

    if ($mmdb !== null) {
        $tar->addFromString('GeoLite2-Country_20261128/GeoLite2-Country.mmdb', $mmdb);
    }

    $tar->compress(Phar::GZ);
    $bytes = (string) file_get_contents($dir.'/GeoLite2-Country.tar.gz');
    File::deleteDirectory($dir);

    return $bytes;
}

it('downloads the database with the MaxMind credentials and swaps it in', function (): void {
    Http::fake(['download.maxmind.com/*' => Http::response(geoLiteArchive(fakeMmdb()))]);

    $this->artisan('authman:geoip-update')->assertSuccessful();

    expect(file_get_contents($this->geoDir.'/GeoLite2-Country.mmdb'))->toBe(fakeMmdb())
        ->and(File::files($this->geoDir))->toHaveCount(1);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Basic '.base64_encode('123456:secret-key')));
});

it('keeps the current file when the download fails or holds no database', function (): void {
    File::ensureDirectoryExists($this->geoDir);
    file_put_contents($this->geoDir.'/GeoLite2-Country.mmdb', 'current');
    Http::fake(['download.maxmind.com/*' => Http::sequence()
        ->push('Invalid license key', 401)
        ->push(geoLiteArchive(null))
        ->push(geoLiteArchive('not a maxmind database'))]);

    $this->artisan('authman:geoip-update')->assertFailed();
    $this->artisan('authman:geoip-update')->assertFailed();
    $this->artisan('authman:geoip-update')->assertFailed();

    expect(file_get_contents($this->geoDir.'/GeoLite2-Country.mmdb'))->toBe('current')
        ->and(File::files($this->geoDir))->toHaveCount(1);
});

it('needs the MaxMind credentials', function (): void {
    config(['authman.geoip.license_key' => null]);
    Http::fake();

    $this->artisan('authman:geoip-update')->expectsOutputToContain('AUTHMAN_MAXMIND_LICENSE_KEY')->assertFailed();

    Http::assertNothingSent();
});

it('schedules the weekly update only once the credentials are set', function (): void {
    $scheduled = function (): bool {
        app()->forgetInstance(Schedule::class);

        return collect(app(Schedule::class)->events())->contains(fn ($event): bool => str_contains((string) $event->command, 'authman:geoip-update'));
    };

    expect($scheduled())->toBeTrue();

    config(['authman.geoip.account_id' => null]);

    expect($scheduled())->toBeFalse();
});
