<?php

declare(strict_types=1);

namespace VmEngine\Authman\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use VmEngine\Authman\Enums\ActivityEvent;
use VmEngine\Authman\Models\Concerns\PrunedAfterRetention;
use VmEngine\Authman\Support\GeoIp;
use VmEngine\Authman\Support\Translate;
use VmEngine\Authman\Support\Users;

/**
 * One activity log entry, written by Audit::record() and never edited. properties is
 * encrypted: before/after (the changed values), label (the subject's name when recorded),
 * description (custom entries) and any extra details.
 *
 * @property int|null $user_id
 * @property int|null $impersonator_id
 * @property string $event
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property array<string, mixed>|null $properties
 * @property string|null $ip_address
 * @property string|null $country_code
 * @property string|null $user_agent
 * @property CarbonInterface|null $created_at
 */
final class Activity extends Model
{
    use PrunedAfterRetention;

    public const UPDATED_AT = null;

    /** Keys the display builds itself, left out of extras(). */
    private const OWN_KEYS = ['before', 'after', 'label', 'description'];

    protected $fillable = ['user_id', 'impersonator_id', 'event', 'subject_type', 'subject_id', 'properties', 'ip_address', 'country_code', 'user_agent'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['properties' => 'encrypted:array', 'created_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Model, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(Users::model(), 'user_id');
    }

    /**
     * @return BelongsTo<Model, $this>
     */
    public function impersonator(): BelongsTo
    {
        return $this->belongsTo(Users::model(), 'impersonator_id');
    }

    /**
     * Entries where the user acted, acted through impersonation, or was acted on.
     *
     * @param  Builder<self>  $query
     */
    public function scopeInvolving(Builder $query, int|string $userKey): void
    {
        $model = Users::model();

        $query->where(fn (Builder $query) => $query
            ->where('user_id', $userKey)
            ->orWhere('impersonator_id', $userKey)
            ->orWhere(fn (Builder $query) => $query
                ->where('subject_type', (new $model)->getMorphClass())
                ->where('subject_id', (string) $userKey)));
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeInGroup(Builder $query, string $group): void
    {
        if ($group === 'custom') {
            $query->whereNotIn('event', array_column(ActivityEvent::cases(), 'value'));

            return;
        }

        $query->whereIn('event', ActivityEvent::valuesIn($group));
    }

    /**
     * What happened, in the reader's language.
     */
    public function sentence(): string
    {
        $event = ActivityEvent::tryFrom($this->event);

        if ($event !== null) {
            return Translate::line('authman::authman.activity_'.$event->value, ['model' => $this->subjectTypeLabel()]);
        }

        $description = $this->properties['description'] ?? null;

        // A lang key is translated now; plain text comes back as it is.
        return is_string($description) && $description !== '' ? Translate::line($description) : $this->event;
    }

    /**
     * "Ada", "Admin (as Ada)" while impersonating, "System" when nobody was signed in.
     */
    public function actorLabel(): string
    {
        $user = $this->personLabel($this->user, $this->user_id);

        if ($this->impersonator_id === null) {
            return $user;
        }

        return Translate::line('authman::authman.activity_actor_as', [
            'impersonator' => $this->personLabel($this->impersonator, $this->impersonator_id),
            'user' => $user,
        ]);
    }

    public function subjectLabel(): ?string
    {
        if ($this->subject_type === null) {
            return null;
        }

        $label = $this->properties['label'] ?? null;

        return is_string($label) && $label !== '' ? $label : $this->subjectTypeLabel().' #'.$this->subject_id;
    }

    /**
     * The subject's key when the subject is a user, for a link to their page.
     */
    public function subjectUserKey(): ?string
    {
        $model = Users::model();

        return $this->subject_type === (new $model)->getMorphClass() ? $this->subject_id : null;
    }

    public function subjectTypeLabel(): string
    {
        return self::typeLabel((string) $this->subject_type);
    }

    /**
     * "Invoice" for App\Models\Invoice, or for its morph alias.
     */
    public static function typeLabel(string $type): string
    {
        return Str::headline(class_basename(Relation::getMorphedModel($type) ?? $type));
    }

    public function countryName(): ?string
    {
        return $this->country_code === null || $this->country_code === '' ? null : GeoIp::countryName($this->country_code);
    }

    /**
     * The changed values, side by side.
     *
     * @return list<array{label: string, before: string, after: string}>
     */
    public function changes(): array
    {
        $before = (array) ($this->properties['before'] ?? []);
        $after = (array) ($this->properties['after'] ?? []);
        $rows = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
            $key = (string) $key;
            $rows[] = [
                // Abilities ("shop.read") stay as they are; columns get a headline.
                'label' => str_contains($key, '.') ? $key : Str::headline($key),
                'before' => self::show($before[$key] ?? null),
                'after' => self::show($after[$key] ?? null),
            ];
        }

        return $rows;
    }

    /**
     * Everything else recorded with the entry.
     *
     * @return list<array{label: string, value: string}>
     */
    public function extras(): array
    {
        $rows = [];

        foreach (array_diff_key((array) $this->properties, array_flip(self::OWN_KEYS)) as $key => $value) {
            $line = 'authman::authman.activity_extra_'.$key;
            $rows[] = ['label' => Lang::has($line) ? Translate::line($line) : Str::headline((string) $key), 'value' => self::show($value)];
        }

        return $rows;
    }

    private function personLabel(?Model $user, int|string|null $key): string
    {
        return match (true) {
            $key === null => Translate::line('authman::authman.activity_system'),
            $user === null => Translate::line('authman::authman.activity_deleted_user', ['id' => $key]),
            default => (string) ($user->getAttribute('name') ?? $user->getAttribute('email')),
        };
    }

    private static function show(mixed $value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '—';
        }

        if (is_bool($value)) {
            return Translate::line($value ? 'authman::authman.field_yes' : 'authman::authman.field_no');
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        if (is_array($value) && array_is_list($value)) {
            $items = [];

            foreach ($value as $item) {
                $items[] = is_scalar($item) ? (string) $item : (string) json_encode($item);
            }

            return implode(', ', $items);
        }

        return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
