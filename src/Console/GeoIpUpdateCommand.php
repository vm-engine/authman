<?php

declare(strict_types=1);

namespace VmEngine\Authman\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PharData;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;

/**
 * Downloads the free MaxMind GeoLite2 Country database and swaps it in atomically. On any
 * failure the current file stays. Scheduled weekly once the credentials are set.
 */
final class GeoIpUpdateCommand extends Command
{
    public const URL = 'https://download.maxmind.com/geoip/databases/GeoLite2-Country/download?suffix=tar.gz';

    /** Every MaxMind DB file carries this marker before its metadata. */
    private const MARKER = "\xAB\xCD\xEFMaxMind.com";

    protected $signature = 'authman:geoip-update';

    protected $description = 'Download the MaxMind GeoLite2 Country database for sign-in and activity countries';

    public function handle(): int
    {
        $account = (string) config('authman.geoip.account_id');
        $key = (string) config('authman.geoip.license_key');

        if ($account === '' || $key === '') {
            $this->error('Set AUTHMAN_MAXMIND_ACCOUNT_ID and AUTHMAN_MAXMIND_LICENSE_KEY (a free MaxMind account) first.');

            return self::FAILURE;
        }

        $target = (string) config('authman.geoip.database');
        File::ensureDirectoryExists(dirname($target));
        // PharData needs the .tar.gz extension; a random name dodges its per-path cache.
        $archive = dirname($target).'/download-'.Str::random(8).'.tar.gz';

        try {
            $response = Http::withBasicAuth($account, $key)->timeout(120)->get(self::URL);

            if (! $response->successful()) {
                $this->error('MaxMind refused the download (HTTP '.$response->status().'). Check the account id and licence key.');

                return self::FAILURE;
            }

            file_put_contents($archive, $response->body());
            $database = $this->databaseIn($archive);

            if ($database === null) {
                $this->error('The download holds no MaxMind database. The current file was kept.');

                return self::FAILURE;
            }

            file_put_contents($target.'.tmp', $database);
            rename($target.'.tmp', $target);
        } catch (Throwable $exception) {
            $this->error('Could not update the country database: '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            File::delete([$archive, $target.'.tmp']);
        }

        $this->info('Country database updated: '.$target);

        return self::SUCCESS;
    }

    private function databaseIn(string $archive): ?string
    {
        foreach (new RecursiveIteratorIterator(new PharData($archive)) as $file) {
            if (! $file instanceof SplFileInfo || ! str_ends_with($file->getFilename(), '.mmdb')) {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());

            return str_contains(substr($contents, -131072), self::MARKER) ? $contents : null;
        }

        return null;
    }
}
