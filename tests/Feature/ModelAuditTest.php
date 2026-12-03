<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use VmEngine\Authman\Models\Activity;
use VmEngine\Authman\Support\ModelAuditor;
use VmEngine\Authman\Tests\Fixtures\Invoice;

beforeEach(function (): void {
    Schema::create('invoices', function (Blueprint $table): void {
        $table->id();
        $table->string('number');
        $table->decimal('total', 10, 2);
        $table->text('notes')->nullable();
        $table->string('internal')->nullable();
        $table->string('secret')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
    // A missing class and a non-model are skipped without complaint.
    config(['authman.audit.models' => [Invoice::class => ['except' => ['internal']], 'App\\Models\\Missing', stdClass::class]]);
    ModelAuditor::observeConfigured();
    $this->actingAs(makeUser(['name' => 'Ada']));
});

/**
 * @return list<array{event: string, properties: array<string, mixed>|null}>
 */
function invoiceEntries(): array
{
    return Activity::query()->orderBy('id')->get()
        ->map(fn (Activity $entry): array => ['event' => $entry->event, 'properties' => $entry->properties])
        ->all();
}

it('records creates, changes, deletes and restores, minus excepted and hidden columns', function (): void {
    $invoice = Invoice::query()->create(['number' => 'INV-1', 'total' => 100, 'internal' => 'x', 'secret' => 's']);
    $invoice->update(['total' => 150, 'internal' => 'y']);
    $invoice->update(['internal' => 'z']);
    $invoice->delete();
    $invoice->restore();

    $entries = invoiceEntries();
    expect(array_column($entries, 'event'))->toBe(['model_created', 'model_updated', 'model_deleted', 'model_restored'])
        ->and($entries[0]['properties']['after'])->toBe(['number' => 'INV-1', 'total' => 100])
        ->and($entries[1]['properties'])->toMatchArray(['before' => ['total' => 100], 'after' => ['total' => 150]])
        ->and($entries[2]['properties']['before'])->toBe(['number' => 'INV-1', 'total' => 150])
        ->and(Activity::query()->latest('id')->first()?->sentence())->toBe('Invoice restored')
        ->and(Activity::query()->first()?->subjectLabel())->toBe('Invoice #'.$invoice->id);
});

it('cuts long values', function (): void {
    config(['authman.audit.max_value_length' => 10]);

    Invoice::query()->create(['number' => 'INV-2', 'total' => 1, 'notes' => str_repeat('n', 50)]);

    expect(invoiceEntries()[0]['properties']['after']['notes'])->toBe(str_repeat('n', 10).'…');
});

it('drops the entries of a rolled-back transaction', function (): void {
    rescue(fn () => DB::transaction(function (): void {
        Invoice::query()->create(['number' => 'INV-3', 'total' => 1]);

        throw new RuntimeException('rolled back');
    }), report: false);

    expect(Activity::query()->count())->toBe(0);
});
