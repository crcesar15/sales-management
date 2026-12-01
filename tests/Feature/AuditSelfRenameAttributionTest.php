<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\actingAs;

/** @return array<string, string> */
function selfRenameInertiaHeaders(): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
    ];
}

it('preserves self-rename attribution by id without disclosing either name in audit responses', function () {
    $this->withoutVite();
    $auditor = User::factory()->create(['first_name' => 'AuditReaderOnly', 'last_name' => 'DistinctReader']);
    $auditor->givePermissionTo(PermissionsEnum::ACTIVITY_LOGS_VIEW);
    $actor = User::factory()->create(['first_name' => 'SyntheticFormerFirst37', 'last_name' => 'SyntheticFormerLast37']);

    actingAs($actor);
    $actor->update(['first_name' => 'SyntheticReplacementFirst37', 'last_name' => 'SyntheticReplacementLast37']);
    $entry = Activity::query()
        ->where('subject_type', User::class)
        ->where('subject_id', $actor->id)
        ->where('event', 'updated')
        ->where('causer_type', User::class)
        ->where('causer_id', $actor->id)
        ->first();
    expect($entry)->not->toBeNull();
    if ($entry === null) {
        throw new RuntimeException('Expected the self-caused user update activity.');
    }
    expect(data_get($entry->properties, 'old.first_name'))->toBe('SyntheticFormerFirst37')
        ->and(data_get($entry->properties, 'old.last_name'))->toBe('SyntheticFormerLast37')
        ->and(data_get($entry->properties, 'attributes.first_name'))->toBe('SyntheticReplacementFirst37')
        ->and(data_get($entry->properties, 'attributes.last_name'))->toBe('SyntheticReplacementLast37');
    $original = [$entry->getRawOriginal('description'), $entry->getRawOriginal('properties')];
    $query = ['filter' => 'user', 'event' => 'updated'];
    $safeCauser = function (mixed $causer) use ($actor): bool {
        if ($causer instanceof Collection) {
            $causer = $causer->all();
        }

        return is_array($causer)
            && ($causer['id'] ?? null) === $actor->id
            && (! array_key_exists('full_name', $causer) || $causer['full_name'] === null);
    };

    $initial = actingAs($auditor)->get(route('activity-logs', $query));
    $initial->assertSuccessful()->assertInertia(fn (Assert $page) => $page
        ->component('ActivityLogs/Index')
        ->has('activityLogs.data', 1)
        ->where('activityLogs.data.0.id', $entry->id)
        ->where('activityLogs.data.0.text_change_fields', ['first_name', 'last_name'])
        ->where('activityLogs.data.0.causer', $safeCauser));
    $subsequent = actingAs($auditor)->get(route('activity-logs', $query), selfRenameInertiaHeaders());
    $subsequent->assertSuccessful()
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'ActivityLogs/Index')
        ->assertJsonPath('props.activityLogs.data.0.id', $entry->id)
        ->assertJsonPath('props.activityLogs.data.0.text_change_fields', ['first_name', 'last_name'])
        ->assertJsonPath('props.activityLogs.data.0.causer', $safeCauser);
    foreach ([$initial->getContent(), $subsequent->getContent()] as $body) {
        if (! is_string($body)) {
            throw new RuntimeException('Expected a complete audit response.');
        }
        foreach (['SyntheticFormerFirst37', 'SyntheticFormerLast37', 'SyntheticReplacementFirst37', 'SyntheticReplacementLast37'] as $hidden) {
            expect(Str::contains($body, $hidden))->toBeFalse();
        }
    }
    $entry->refresh();
    expect([$entry->getRawOriginal('description'), $entry->getRawOriginal('properties')])->toBe($original);
});

it('distinguishes system activity from an unaffected unrelated actor', function () {
    $this->withoutVite();
    $auditor = User::factory()->create();
    $auditor->givePermissionTo(PermissionsEnum::ACTIVITY_LOGS_VIEW);
    $subject = User::factory()->create();
    $other = User::factory()->create(['first_name' => 'UnrelatedAuditActor', 'last_name' => 'Attribution']);
    $system = Activity::create([
        'log_name' => 'synthetic-system-attribution',
        'description' => 'updated',
        'event' => 'updated',
        'subject_type' => User::class,
        'subject_id' => $subject->id,
        'properties' => ['old' => ['status' => 'inactive'], 'attributes' => ['status' => 'active']],
        'causer_type' => null,
        'causer_id' => null,
    ]);
    $unrelated = Activity::create([
        'log_name' => 'synthetic-other-attribution',
        'description' => 'updated',
        'event' => 'updated',
        'subject_type' => User::class,
        'subject_id' => $subject->id,
        'properties' => ['old' => ['status' => 'inactive'], 'attributes' => ['status' => 'active']],
        'causer_type' => User::class,
        'causer_id' => $other->id,
    ]);

    actingAs($auditor)->get(route('activity-logs', ['filter' => 'synthetic-system-attribution']), selfRenameInertiaHeaders())
        ->assertSuccessful()
        ->assertJsonStructure(['props' => ['activityLogs' => ['data' => [['causer']]]]])
        ->assertJsonPath('props.activityLogs.data.0.id', $system->id)
        ->assertJsonPath('props.activityLogs.data.0.causer', fn (mixed $causer): bool => $causer === null
            || (is_array($causer) && ($causer['id'] ?? null) === null && ($causer['full_name'] ?? null) === null));
    actingAs($auditor)->get(route('activity-logs', ['filter' => 'synthetic-other-attribution']), selfRenameInertiaHeaders())
        ->assertSuccessful()
        ->assertJsonStructure(['props' => ['activityLogs' => ['data' => [['causer' => ['id', 'full_name']]]]]])
        ->assertJsonPath('props.activityLogs.data.0.id', $unrelated->id)
        ->assertJsonPath('props.activityLogs.data.0.causer.id', $other->id)
        ->assertJsonPath('props.activityLogs.data.0.causer.full_name', 'UnrelatedAuditActor Attribution');
});
