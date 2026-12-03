<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use VmEngine\Authman\Enums\ActivityEvent;

/**
 * Records created / updated / deleted / restored for the models in config('authman.audit.models').
 *
 * Never recorded: the global 'except' columns, the model's own 'except', its $hidden attributes
 * and its key. Like any Eloquent observer it misses saveQuietly(), withoutEvents() and mass
 * updates (Model::query()->update()).
 */
final class ModelAuditor
{
    /**
     * Observe every configured model; classes that don't exist or aren't models are skipped.
     */
    public static function observeConfigured(): void
    {
        foreach (array_keys(self::models()) as $class) {
            if (is_subclass_of($class, Model::class)) {
                $class::observe(self::class);
            }
        }
    }

    public function created(Model $model): void
    {
        Audit::record(ActivityEvent::ModelCreated->value, $model, ['after' => $this->recorded($model, $model->getAttributes())]);
    }

    public function updated(Model $model): void
    {
        $changes = $this->recorded($model, $model->getChanges());

        if ($changes === []) {
            return;
        }

        Audit::record(ActivityEvent::ModelUpdated->value, $model, [
            'before' => array_intersect_key($model->getRawOriginal(), $changes),
            'after' => $changes,
        ]);
    }

    public function deleted(Model $model): void
    {
        Audit::record(ActivityEvent::ModelDeleted->value, $model, ['before' => $this->recorded($model, $model->getRawOriginal())]);
    }

    public function restored(Model $model): void
    {
        Audit::record(ActivityEvent::ModelRestored->value, $model);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function recorded(Model $model, array $attributes): array
    {
        return Arr::except($attributes, [
            ...array_map('strval', (array) config('authman.audit.except', [])),
            ...(self::models()[$model::class] ?? []),
            ...$model->getHidden(),
            $model->getKeyName(),
        ]);
    }

    /**
     * Configured models and their own excepted columns.
     *
     * @return array<string, list<string>>
     */
    private static function models(): array
    {
        $models = [];

        foreach ((array) config('authman.audit.models', []) as $key => $value) {
            [$class, $options] = is_int($key) ? [(string) $value, []] : [(string) $key, (array) $value];
            $models[$class] = array_values(array_map('strval', (array) ($options['except'] ?? [])));
        }

        return $models;
    }
}
