<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use VmEngine\Authman\Contracts\CountryDatabase;
use VmEngine\Authman\Models\LoginAttempt;
use VmEngine\Authman\Support\GeoIp;
use VmEngine\Authman\Support\MaxMindCountryDatabase;
use VmEngine\Authman\Tests\Fixtures\FakeCountryDatabase;

/**
 * @param  array<string, string>  $headers
 */
function requestFrom(string $ip, array $headers = []): Request
{
    $request = Request::create('/', 'GET', server: ['REMOTE_ADDR' => $ip]);

    foreach ($headers as $name => $value) {
        $request->headers->set($name, $value);
    }

    return $request;
}

it('looks up public addresses and skips private and reserved ones', function (): void {
    $database = new FakeCountryDatabase(['8.8.8.8' => 'US', '10.0.0.1' => 'XX']);
    $this->app->instance(CountryDatabase::class, $database);

    expect(app(GeoIp::class)->forRequest(requestFrom('8.8.8.8')))->toBe('US')
        ->and(app(GeoIp::class)->forRequest(requestFrom('1.1.1.1')))->toBeNull()
        ->and(app(GeoIp::class)->forRequest(requestFrom('10.0.0.1')))->toBeNull()
        ->and(app(GeoIp::class)->forRequest(requestFrom('127.0.0.1')))->toBeNull()
        ->and($database->lookups)->toBe(['8.8.8.8', '1.1.1.1']);
});

it('trusts the Cloudflare country header only when told to', function (): void {
    $this->app->instance(CountryDatabase::class, new FakeCountryDatabase(['8.8.8.8' => 'US']));
    $request = requestFrom('8.8.8.8', ['CF-IPCountry' => 'id']);

    expect(app(GeoIp::class)->forRequest($request))->toBe('US');

    config(['authman.geoip.cloudflare' => true]);

    expect(app(GeoIp::class)->forRequest($request))->toBe('ID')
        ->and(app(GeoIp::class)->forRequest(requestFrom('8.8.8.8', ['CF-IPCountry' => 'XX'])))->toBe('US');
});

it('treats a missing or broken database file as unknown', function (): void {
    $broken = (string) tempnam(sys_get_temp_dir(), 'authman-mmdb');
    file_put_contents($broken, 'not a database');

    expect((new MaxMindCountryDatabase('/nonexistent/GeoLite2-Country.mmdb'))->country('8.8.8.8'))->toBeNull()
        ->and((new MaxMindCountryDatabase($broken))->country('8.8.8.8'))->toBeNull();

    unlink($broken);
});

it('records the country of sign-in attempts', function (): void {
    $this->app->instance(CountryDatabase::class, new FakeCountryDatabase(['8.8.8.8' => 'US']));
    makeUser();

    $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8']);
    postLogin('ada@example.test', 'wrong-password');

    expect(LoginAttempt::query()->value('country_code'))->toBe('US');
});

it('names countries in the app language', function (): void {
    expect(GeoIp::countryName('ID'))->toBe('Indonesia');

    app()->setLocale('id');

    expect(GeoIp::countryName('DE'))->toBe('Jerman');
});
