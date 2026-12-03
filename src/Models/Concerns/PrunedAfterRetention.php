<?php

declare(strict_types=1);

namespace VmEngine\Authman\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * `php artisan model:prune` deletes rows older than authman.audit.retention_days (null keeps them).
 */
trait PrunedAfterRetention
{
    use MassPrunable;

    /**
     * @return Builder<covariant Model>
     */
    public function prunable(): Builder
    {
        $days = config('authman.audit.retention_days');

        return is_numeric($days)
            ? static::query()->where('created_at', '<', now()->subDays((int) $days))
            : static::query()->whereRaw('1 = 0');
    }
}
