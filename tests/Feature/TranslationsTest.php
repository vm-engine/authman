<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use VmEngine\Authman\Enums\ActivityEvent;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Enums\LoginFailureReason;

function authmanLang(string $locale): array
{
    return require dirname(__DIR__, 2)."/lang/{$locale}/authman.php";
}

it('ships the same keys in English and Indonesian', function (): void {
    expect(array_keys(authmanLang('id')))->toEqualCanonicalizing(array_keys(authmanLang('en')));
});

it('has an English line for every authman key the code uses', function (): void {
    $used = [];

    foreach ([...File::allFiles(dirname(__DIR__, 2).'/src'), ...File::allFiles(dirname(__DIR__, 2).'/resources/views')] as $file) {
        // A trailing underscore is a prefix completed at runtime (channel_.$value); see below.
        preg_match_all('/authman::authman\.([a-z0-9_]*[a-z0-9])\b/', $file->getContents(), $matches);
        $used = [...$used, ...$matches[1]];
    }

    expect(array_values(array_diff(array_unique($used), array_keys(authmanLang('en')))))->toBe([]);
});

it('has a line for every sign-in channel and failure reason', function (): void {
    $keys = [
        ...array_map(static fn (LoginChannel $case): string => 'channel_'.$case->value, LoginChannel::cases()),
        ...array_map(static fn (LoginFailureReason $case): string => 'reason_'.$case->value, LoginFailureReason::cases()),
    ];

    expect(array_values(array_diff($keys, array_keys(authmanLang('en')))))->toBe([]);
});

it('has a line for every activity event and group', function (): void {
    $keys = [
        ...array_map(static fn (ActivityEvent $event): string => 'activity_'.$event->value, ActivityEvent::cases()),
        ...array_map(static fn (string $group): string => 'activity_group_'.$group, ActivityEvent::GROUPS),
    ];

    expect(array_values(array_diff($keys, array_keys(authmanLang('en')))))->toBe([]);
});
