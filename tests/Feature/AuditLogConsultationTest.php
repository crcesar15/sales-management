<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\actingAs;

/** @return array<string, string> */
function auditInertiaHeaders(): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
    ];
}

it('protects historical evidence in initial HTML and subsequent Inertia props without rewriting it', function () {
    $this->withoutVite();
    $auditor = User::factory()->create();
    $auditor->givePermissionTo(PermissionsEnum::ACTIVITY_LOGS_VIEW);
    $assigned = Store::factory()->create();
    $outside = Store::factory()->create();
    $auditor->stores()->attach($assigned);

    $secrets = ['SyntheticDescriptionSecret37', 'SyntheticTopToken37', 'SyntheticNestedToken37', 'SyntheticOldSecret37', 'SyntheticNewSecret37', 'SyntheticMalformedSecret37'];
    $legacy = Activity::create([
        'log_name' => 'synthetic-audit-legacy',
        'description' => 'legacy ' . $secrets[0],
        'event' => 'updated',
        'subject_type' => Store::class,
        'subject_id' => $outside->id,
        'created_at' => now()->subDays(30),
        'properties' => [
            'token' => $secrets[1],
            'context' => ['items' => [['password' => $secrets[2]]]],
            'old' => ['status' => 'inactive', 'cost' => 12.5, 'password' => $secrets[3]],
            'attributes' => ['status' => 'active', 'cost' => 15.5, 'purchase_price' => 21.75, 'nested' => [['remember_token' => $secrets[4]]]],
        ],
    ]);
    $malformed = Activity::create([
        'log_name' => 'synthetic-audit-legacy',
        'description' => 'unknown ' . $secrets[5],
        'event' => 'updated',
        'properties' => ['old' => 'malformed ' . $secrets[5], 'attributes' => ['status' => 'active']],
        'created_at' => now()->subDays(20),
    ]);
    $new = Activity::create([
        'log_name' => 'synthetic-audit-legacy',
        'description' => 'updated',
        'event' => 'updated',
        'subject_type' => Store::class,
        'subject_id' => $assigned->id,
        'properties' => ['old' => ['status' => 'inactive'], 'attributes' => ['status' => 'active']],
        'created_at' => now(),
    ]);
    $before = [$legacy->getRawOriginal('description'), $legacy->getRawOriginal('properties'), $malformed->getRawOriginal('description'), $malformed->getRawOriginal('properties')];
    $query = ['filter' => 'synthetic-audit-legacy', 'order_by' => 'created_at', 'order_direction' => 'desc'];
    $initial = actingAs($auditor)->get(route('activity-logs', $query));
    $initial->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ActivityLogs/Index')
            ->has('activityLogs.data', 3)
            ->has('activityLogs.meta.current_page')
            ->has('activityLogs.meta.last_page')
            ->has('activityLogs.meta.per_page')
            ->has('activityLogs.meta.total')
            ->where('filters.filter', 'synthetic-audit-legacy'));
    $subsequent = actingAs($auditor)->get(route('activity-logs', $query), auditInertiaHeaders());
    $subsequent->assertSuccessful()
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'ActivityLogs/Index')
        ->assertJsonStructure(['props' => ['activityLogs' => ['data']]])
        ->assertJsonPath('props.activityLogs.data', fn (mixed $data): bool => is_array($data))
        ->assertJsonCount(3, 'props.activityLogs.data')
        ->assertJsonPath('props.filters.filter', 'synthetic-audit-legacy');
    $rows = $subsequent->json('props.activityLogs.data');
    if (! is_array($rows)) {
        throw new RuntimeException('Expected audit rows to be an array.');
    }
    expect(collect($rows)->pluck('id')->sort()->values()->all())
        ->toBe(collect([$legacy->id, $malformed->id, $new->id])->sort()->values()->all());
    foreach ([$initial->getContent(), $subsequent->getContent()] as $content) {
        if (! is_string($content)) {
            throw new RuntimeException('Expected a complete response body.');
        }
        foreach ($secrets as $secret) {
            expect(Str::contains($content, $secret))->toBeFalse();
        }
        expect($content)->toContain('inactive', 'active', '12.5', '15.5', '21.75');
    }
    $legacy->refresh();
    $malformed->refresh();
    expect([$legacy->getRawOriginal('description'), $legacy->getRawOriginal('properties'), $malformed->getRawOriginal('description'), $malformed->getRawOriginal('properties')])->toBe($before);
});

it('denies both initial and filtered visits without the audit grant', function () {
    $user = User::factory()->create();
    $user->stores()->attach(Store::factory()->create());
    actingAs($user)->getJson(route('activity-logs'))->assertForbidden();
    actingAs($user)->getJson(route('activity-logs', ['filter' => 'synthetic', 'event' => 'updated']), auditInertiaHeaders())->assertForbidden();
});

it('returns applied search, event, ordering and bounded pages through the web collection', function (string $direction) {
    $auditor = User::factory()->create();
    $auditor->givePermissionTo(PermissionsEnum::ACTIVITY_LOGS_VIEW);
    $older = Activity::create(['log_name' => 'synthetic-page-37', 'description' => 'updated', 'event' => 'updated', 'created_at' => now()->subDays(2)]);
    $newer = Activity::create(['log_name' => 'synthetic-page-37', 'description' => 'updated', 'event' => 'updated', 'created_at' => now()->subDay()]);
    Activity::create(['log_name' => 'synthetic-page-37', 'description' => 'created', 'event' => 'created']);
    $expected = $direction === 'asc' ? [$older->id, $newer->id] : [$newer->id, $older->id];
    $query = ['filter' => 'synthetic-page-37', 'event' => 'updated', 'order_by' => 'created_at', 'order_direction' => $direction, 'per_page' => 1];
    foreach ([1, 2] as $pageNumber) {
        actingAs($auditor)->get(route('activity-logs', [...$query, 'page' => $pageNumber]), auditInertiaHeaders())
            ->assertSuccessful()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'ActivityLogs/Index')
            ->assertJsonStructure(['props' => ['activityLogs' => ['data']]])
            ->assertJsonPath('props.activityLogs.data', fn (mixed $data): bool => is_array($data))
            ->assertJsonCount(1, 'props.activityLogs.data')
            ->assertJsonPath('props.activityLogs.data.0.id', $expected[$pageNumber - 1])
            ->assertJsonPath('props.activityLogs.meta.current_page', $pageNumber)
            ->assertJsonPath('props.activityLogs.meta.last_page', 2)
            ->assertJsonPath('props.activityLogs.meta.per_page', 1)
            ->assertJsonPath('props.activityLogs.meta.total', 2)
            ->assertJsonPath('props.filters.filter', 'synthetic-page-37')
            ->assertJsonPath('props.filters.event', 'updated')
            ->assertJsonPath('props.filters.order_by', 'created_at')
            ->assertJsonPath('props.filters.order_direction', $direction);
    }
})->with(['asc', 'desc']);

it('does not search hidden credentials in historical descriptions', function () {
    $auditor = User::factory()->create();
    $auditor->givePermissionTo(PermissionsEnum::ACTIVITY_LOGS_VIEW);
    Activity::create(['log_name' => 'synthetic-hidden-search', 'description' => 'untrusted SyntheticSearchSecret37', 'event' => 'updated']);
    actingAs($auditor)->get(route('activity-logs', ['filter' => 'SyntheticSearchSecret37']), auditInertiaHeaders())
        ->assertSuccessful()
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonStructure(['props' => ['activityLogs' => ['data']]])
        ->assertJsonPath('props.activityLogs.data', fn (mixed $data): bool => is_array($data))
        ->assertJsonCount(0, 'props.activityLogs.data')
        ->assertJsonPath('props.activityLogs.meta.total', 0);
});

it('validates the retained web pagination and sort bounds', function (array $query, string $field) {
    $auditor = User::factory()->create();
    $auditor->givePermissionTo(PermissionsEnum::ACTIVITY_LOGS_VIEW);
    actingAs($auditor)->getJson(route('activity-logs', $query))->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'page below one' => [['page' => 0], 'page'],
    'page size below one' => [['per_page' => 0], 'per_page'],
    'page size above maximum' => [['per_page' => 101], 'per_page'],
    'invalid direction' => [['order_direction' => 'invalid'], 'order_direction'],
    'invalid sort' => [['order_by' => 'description'], 'order_by'],
    'invalid event' => [['event' => 'invalid'], 'event'],
]);
