<?php

declare(strict_types=1);

namespace VmEngine\Authman\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use VmEngine\WireUtil\WithDeleteToken;

/**
 * @property CarbonInterface $blocked_until
 */
final class BlockedIp extends Model
{
    use WithDeleteToken;

    protected $fillable = ['ip_address', 'blocked_until', 'reason'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['blocked_until' => 'datetime'];
    }

    /**
     * When the block on this IP ends, or null if it isn't blocked.
     */
    public static function activeUntil(string $ip): ?CarbonInterface
    {
        $row = self::query()->where('ip_address', $ip)->where('blocked_until', '>', now())->first();

        return $row?->blocked_until;
    }
}
