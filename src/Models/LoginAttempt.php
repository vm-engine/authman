<?php

declare(strict_types=1);

namespace VmEngine\Authman\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Enums\LoginFailureReason;
use VmEngine\Authman\Models\Concerns\PrunedAfterRetention;
use VmEngine\Authman\Support\GeoIp;

final class LoginAttempt extends Model
{
    use PrunedAfterRetention;

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'login', 'ip_address', 'country_code', 'user_agent', 'channel', 'succeeded', 'failure_reason'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'succeeded' => 'boolean',
            'channel' => LoginChannel::class,
            'failure_reason' => LoginFailureReason::class,
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Model, $this>
     */
    public function user(): BelongsTo
    {
        /** @var class-string<Model> $model */
        $model = config('auth.providers.users.model');

        return $this->belongsTo($model, 'user_id');
    }

    public function countryName(): ?string
    {
        $code = $this->getAttribute('country_code');

        return is_string($code) && $code !== '' ? GeoIp::countryName($code) : null;
    }
}
