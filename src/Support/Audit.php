<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use VmEngine\Authman\Models\Activity;

/**
 * The activity log's one way in. It captures:
 * - who: the signed-in user, and the admin behind them while impersonating
 * - from where: IP address, country and device
 * - what: the event, the subject and the properties
 *
 * The entry is written once the surrounding transaction commits, and dropped if it rolls back.
 *
 *     Audit::record('shop.refund', $order, ['amount' => 25], 'Refunded an order');
 */
final class Audit
{
    /**
     * @param  string  $event  authman's own are ActivityEvent values; name yours freely ("shop.refund")
     * @param  array<string, mixed>  $properties  'before' / 'after' maps show as a changes table, anything else as details
     * @param  string|null  $description  what a custom entry shows: plain text, or a lang key translated when shown
     * @param  Model|null  $actor  who did it, when that isn't the signed-in user; no impersonation context is added then
     */
    public static function record(string $event, ?Model $subject = null, array $properties = [], ?string $description = null, ?Model $actor = null): void
    {
        $request = self::request();
        $who = $actor === null ? self::signedIn() : ['user_id' => $actor->getKey(), 'impersonator_id' => null];

        $attributes = [
            ...$who,
            'event' => Str::limit($event, 100, ''),
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject === null ? null : (string) $subject->getKey(),
            'properties' => self::properties($properties, $subject, $description),
            'ip_address' => $request?->ip(),
            'country_code' => $request === null ? null : app(GeoIp::class)->forRequest($request),
            'user_agent' => $request === null ? null : Str::limit((string) $request->userAgent(), 1000, ''),
        ];

        DB::connection($subject?->getConnectionName())->afterCommit(static function () use ($attributes): void {
            Activity::query()->create($attributes);
        });
    }

    /**
     * The attributes that differ, as ['before' => [...], 'after' => [...]], or [] when none do.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array<string, mixed>>
     */
    public static function diff(array $before, array $after): array
    {
        $old = [];
        $new = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
            // A JSON round trip turns dates, enums and casts into what the log stores.
            $from = json_decode((string) json_encode($before[$key] ?? null), true);
            $to = json_decode((string) json_encode($after[$key] ?? null), true);

            if ($from !== $to) {
                $old[$key] = $from;
                $new[$key] = $to;
            }
        }

        return $old === [] ? [] : ['before' => $old, 'after' => $new];
    }

    /**
     * @return array{user_id: mixed, impersonator_id: int|string|null}
     */
    private static function signedIn(): array
    {
        $user = Auth::guard((string) config('fortify.guard', 'web'))->user();
        $impersonator = session(Impersonation::SESSION_KEY);

        return [
            'user_id' => $user instanceof Model ? $user->getKey() : null,
            'impersonator_id' => is_int($impersonator) || is_string($impersonator) ? $impersonator : null,
        ];
    }

    /**
     * Console commands and queue workers get a made-up request (127.0.0.1): no address then.
     */
    private static function request(): ?Request
    {
        return app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private static function properties(array $properties, ?Model $subject, ?string $description): array
    {
        $limit = max(1, (int) config('authman.audit.max_value_length', 1000));

        foreach (['before', 'after'] as $side) {
            $values = $properties[$side] ?? null;

            if (is_array($values)) {
                $properties[$side] = array_map(
                    static fn (mixed $value): mixed => is_string($value) && mb_strlen($value) > $limit ? mb_substr($value, 0, $limit).'…' : $value,
                    $values,
                );
            }
        }

        if ($subject !== null && ! isset($properties['label'])) {
            $properties['label'] = self::label($subject);
        }

        if ($description !== null && $description !== '') {
            $properties['description'] = $description;
        }

        return $properties;
    }

    /**
     * The subject's name as it was, so the entry still reads well once it's renamed or gone.
     */
    private static function label(Model $subject): string
    {
        $attributes = $subject->getAttributes();

        foreach (['name', 'title', 'email'] as $key) {
            $value = $attributes[$key] ?? null;

            if (is_string($value) && $value !== '') {
                return Str::limit($value, 120);
            }
        }

        return Activity::typeLabel($subject->getMorphClass()).' #'.$subject->getKey();
    }
}
