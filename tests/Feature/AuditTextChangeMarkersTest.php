<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Brand;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\actingAs;

/** @return array<string, string> */
function textMarkerInertiaHeaders(): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
    ];
}

it('projects a real brand rename as a value-free marker in HTML and Inertia and excludes both values from search', function () {
    $this->withoutVite();
    $auditor = User::factory()->create();
    $auditor->givePermissionTo(PermissionsEnum::ACTIVITY_LOGS_VIEW);
    $old = 'SyntheticBrandBeforeMarker37';
    $new = 'SyntheticBrandAfterMarker37';
    $brand = Brand::factory()->create(['name' => $old]);
    $brand->update(['name' => $new]);
    $activity = Activity::query()->where('subject_type', Brand::class)->where('subject_id', $brand->id)->where('event', 'updated')->first();
    expect($activity)->not->toBeNull();
    if ($activity === null) {
        throw new RuntimeException('Expected the real brand update activity.');
    }
    $before = [$activity->getRawOriginal('description'), $activity->getRawOriginal('properties')];
    $query = ['filter' => 'brand', 'event' => 'updated'];

    $initial = actingAs($auditor)->get(route('activity-logs', $query));
    $initial->assertSuccessful()->assertInertia(fn (Assert $page) => $page
        ->component('ActivityLogs/Index')
        ->has('activityLogs.data', 1)
        ->where('activityLogs.data.0.id', $activity->id)
        ->where('activityLogs.data.0.text_change_fields', ['name']));
    $subsequent = actingAs($auditor)->get(route('activity-logs', $query), textMarkerInertiaHeaders());
    $subsequent->assertSuccessful()
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('props.activityLogs.data.0.id', $activity->id)
        ->assertJsonPath('props.activityLogs.data.0.text_change_fields', ['name']);
    foreach ([$initial->getContent(), $subsequent->getContent()] as $body) {
        if (! is_string($body)) {
            throw new RuntimeException('Expected a complete response body.');
        }
        expect(Str::contains($body, $old))->toBeFalse()
            ->and(Str::contains($body, $new))->toBeFalse();
    }
    foreach ([$old, $new] as $hidden) {
        actingAs($auditor)->get(route('activity-logs', ['filter' => $hidden]), textMarkerInertiaHeaders())
            ->assertSuccessful()
            ->assertJsonPath('props.filters.filter', $hidden)
            ->assertJsonStructure(['props' => ['activityLogs' => ['data', 'meta' => ['total']]]])
            ->assertJsonPath('props.activityLogs.data', [])
            ->assertJsonPath('props.activityLogs.meta.total', 0);
    }
    $activity->refresh();
    expect([$activity->getRawOriginal('description'), $activity->getRawOriginal('properties')])->toBe($before);
});

it('preserves a historical user email change marker and independent typed diffs globally without exposing text values', function () {
    $this->withoutVite();
    $auditor = User::factory()->create();
    $auditor->givePermissionTo(PermissionsEnum::ACTIVITY_LOGS_VIEW);
    $auditor->stores()->attach(Store::factory()->create());
    $outside = Store::factory()->create();
    $subject = User::factory()->create();
    $subject->stores()->attach($outside);
    $old = 'SyntheticPreviousMarker37@example.test';
    $new = 'SyntheticReplacementMarker37@example.test';
    $activity = Activity::create([
        'log_name' => 'synthetic-marker-history',
        'description' => 'legacy text ' . $old . ' ' . $new,
        'event' => 'updated',
        'subject_type' => User::class,
        'subject_id' => $subject->id,
        'properties' => [
            'old' => ['email' => $old, 'status' => 'inactive', 'cost' => 12.5],
            'attributes' => ['email' => $new, 'status' => 'active', 'cost' => 15.5],
        ],
        'created_at' => now()->subDays(30),
    ]);
    $before = [$activity->getRawOriginal('description'), $activity->getRawOriginal('properties')];
    $query = ['filter' => 'synthetic-marker-history'];
    $initial = actingAs($auditor)->get(route('activity-logs', $query));
    $initial->assertSuccessful()->assertInertia(fn (Assert $page) => $page
        ->component('ActivityLogs/Index')
        ->has('activityLogs.data', 1)
        ->where('activityLogs.data.0.id', $activity->id)
        ->where('activityLogs.data.0.text_change_fields', ['email'])
        ->where('activityLogs.data.0.properties.old.status', 'inactive')
        ->where('activityLogs.data.0.properties.attributes.status', 'active')
        ->where('activityLogs.data.0.properties.old.cost', 12.5)
        ->where('activityLogs.data.0.properties.attributes.cost', 15.5));
    $subsequent = actingAs($auditor)->get(route('activity-logs', $query), textMarkerInertiaHeaders());
    $subsequent->assertSuccessful()
        ->assertJsonPath('props.activityLogs.data.0.id', $activity->id)
        ->assertJsonPath('props.activityLogs.data.0.text_change_fields', ['email'])
        ->assertJsonPath('props.activityLogs.data.0.properties.old.cost', 12.5)
        ->assertJsonPath('props.activityLogs.data.0.properties.attributes.cost', 15.5);
    foreach ([$initial->getContent(), $subsequent->getContent()] as $body) {
        if (! is_string($body)) {
            throw new RuntimeException('Expected a complete response body.');
        }
        expect(Str::contains($body, $old))->toBeFalse()
            ->and(Str::contains($body, $new))->toBeFalse();
    }
    foreach ([$old, $new] as $hidden) {
        actingAs($auditor)->get(route('activity-logs', ['filter' => $hidden]), textMarkerInertiaHeaders())
            ->assertSuccessful()
            ->assertJsonPath('props.filters.filter', $hidden)
            ->assertJsonStructure(['props' => ['activityLogs' => ['data', 'meta' => ['total']]]])
            ->assertJsonPath('props.activityLogs.data', [])
            ->assertJsonPath('props.activityLogs.meta.total', 0);
    }
    $activity->refresh();
    expect([$activity->getRawOriginal('description'), $activity->getRawOriginal('properties')])->toBe($before);

    $unauthorized = User::factory()->create();
    $unauthorized->stores()->attach($outside);
    actingAs($unauthorized)->getJson(route('activity-logs', $query))->assertForbidden();
    actingAs($unauthorized)->getJson(route('activity-logs', $query), textMarkerInertiaHeaders())->assertForbidden();
});

it('emits only justified fixed text identifiers for recognized historical diff shapes', function (string $subject, string $event, array $properties, array $expected) {
    $auditor = User::factory()->create();
    $auditor->givePermissionTo(PermissionsEnum::ACTIVITY_LOGS_VIEW);
    $entry = Activity::create([
        'log_name' => 'synthetic-marker-shape',
        'description' => 'updated',
        'event' => $event,
        'subject_type' => $subject,
        'subject_id' => 987654,
        'properties' => $properties,
    ]);
    $original = $entry->getRawOriginal('properties');
    actingAs($auditor)->get(route('activity-logs', ['filter' => 'synthetic-marker-shape']), textMarkerInertiaHeaders())
        ->assertSuccessful()
        ->assertJsonPath('props.activityLogs.data.0.id', $entry->id)
        ->assertJsonPath('props.activityLogs.data.0.text_change_fields', $expected);
    $entry->refresh();
    expect($entry->getRawOriginal('properties'))->toBe($original);
})->with([
    'null to text' => [Brand::class, 'updated', ['old' => ['name' => null], 'attributes' => ['name' => 'SyntheticNewName37']], ['name']],
    'text to null' => [User::class, 'updated', ['old' => ['email' => 'SyntheticOldEmail37'], 'attributes' => ['email' => null]], ['email']],
    'equal text' => [Brand::class, 'updated', ['old' => ['name' => 'SyntheticEqual37'], 'attributes' => ['name' => 'SyntheticEqual37']], []],
    'equal null' => [User::class, 'updated', ['old' => ['email' => null], 'attributes' => ['email' => null]], []],
    'missing old field' => [Brand::class, 'updated', ['old' => [], 'attributes' => ['name' => 'SyntheticNewName37']], []],
    'missing new field' => [Brand::class, 'updated', ['old' => ['name' => 'SyntheticOldName37'], 'attributes' => []], []],
    'null is not missing' => [User::class, 'updated', ['old' => ['email' => null], 'attributes' => []], []],
    'opaque bucket' => [Brand::class, 'updated', ['old' => 'opaque', 'attributes' => ['name' => 'SyntheticNewName37']], []],
    'nested opaque context' => [Brand::class, 'updated', ['old' => ['context' => ['name' => 'SyntheticOldName37']], 'attributes' => ['context' => ['name' => 'SyntheticNewName37']]], []],
    'credential branch' => [Brand::class, 'updated', ['old' => ['password' => ['name' => 'SyntheticOldName37']], 'attributes' => ['password' => ['name' => 'SyntheticNewName37']]], []],
    'unrecognized field' => [Brand::class, 'updated', ['old' => ['nickname' => 'SyntheticOldName37'], 'attributes' => ['nickname' => 'SyntheticNewName37']], []],
    'unrecognized subject' => [Store::class, 'updated', ['old' => ['name' => 'SyntheticOldName37'], 'attributes' => ['name' => 'SyntheticNewName37']], []],
    'subject field mismatch' => [Brand::class, 'updated', ['old' => ['email' => 'SyntheticOldEmail37'], 'attributes' => ['email' => 'SyntheticNewEmail37']], []],
    'creation is not replacement' => [Brand::class, 'created', ['old' => ['name' => 'SyntheticOldName37'], 'attributes' => ['name' => 'SyntheticNewName37']], []],
    'deletion is not replacement' => [Brand::class, 'deleted', ['old' => ['name' => 'SyntheticOldName37'], 'attributes' => ['name' => 'SyntheticNewName37']], []],
]);

it('retains safe typed changes when the text snapshots cannot justify a marker', function () {
    $auditor = User::factory()->create();
    $auditor->givePermissionTo(PermissionsEnum::ACTIVITY_LOGS_VIEW);
    $entry = Activity::create([
        'log_name' => 'synthetic-marker-safe-siblings',
        'description' => 'updated',
        'event' => 'updated',
        'subject_type' => Brand::class,
        'subject_id' => 987655,
        'properties' => [
            'old' => ['name' => 'SyntheticUnchangedName37', 'status' => 'inactive', 'purchase_price' => 23.5],
            'attributes' => ['name' => 'SyntheticUnchangedName37', 'status' => 'active', 'purchase_price' => 27.5],
        ],
    ]);
    actingAs($auditor)->get(route('activity-logs', ['filter' => 'synthetic-marker-safe-siblings']), textMarkerInertiaHeaders())
        ->assertSuccessful()
        ->assertJsonPath('props.activityLogs.data.0.id', $entry->id)
        ->assertJsonPath('props.activityLogs.data.0.text_change_fields', [])
        ->assertJsonPath('props.activityLogs.data.0.properties.old.status', 'inactive')
        ->assertJsonPath('props.activityLogs.data.0.properties.attributes.status', 'active')
        ->assertJsonPath('props.activityLogs.data.0.properties.old.purchase_price', 23.5)
        ->assertJsonPath('props.activityLogs.data.0.properties.attributes.purchase_price', 27.5);
});
