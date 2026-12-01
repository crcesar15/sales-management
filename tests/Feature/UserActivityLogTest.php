<?php

declare(strict_types=1);

use App\Enums\RolesEnum;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\actingAs;

it('creates activity log when user is created', function () {
    $user = User::factory()->create();

    $activity = Activity::query()
        ->where('subject_type', User::class)
        ->where('subject_id', $user->id)
        ->where('event', 'created')
        ->first();

    expect($activity)->not->toBeNull();
    expect($activity?->log_name)->toBe('user');
    expect($activity?->properties['attributes'] ?? [])->toHaveKeys(['first_name', 'last_name', 'email', 'username']);
});

it('creates activity log when user is updated', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    $user = User::factory()->create();

    $originalName = $user->first_name;
    $user->update(['first_name' => 'UpdatedName']);

    $activity = Activity::query()
        ->where('subject_type', User::class)
        ->where('subject_id', $user->id)
        ->where('event', 'updated')
        ->latest()
        ->first();

    expect($activity)->not->toBeNull();

    $activityProperties = $activity?->properties;

    if (
        isset($activityProperties['attributes'])
            && is_array($activityProperties['attributes'])
            && isset($activityProperties['attributes']['first_name'])
    ) {
        $currentFirstName = $activityProperties['attributes']['first_name'];
    } else {
        $currentFirstName = null;
    }

    if (
        isset($activityProperties['old'])
            && is_array($activityProperties['old'])
            && isset($activityProperties['old']['first_name'])
    ) {
        $oldFirstName = $activityProperties['old']['first_name'];
    } else {
        $oldFirstName = null;
    }

    expect($currentFirstName)->toBe('UpdatedName');
    expect($oldFirstName)->toBe($originalName);
});

it('does not log password in activity properties', function () {
    $user = User::factory()->create();

    $user->update(['password' => 'NewPassword123#']);

    $activities = Activity::query()
        ->where('subject_type', User::class)
        ->where('subject_id', $user->id)
        ->get();

    $activities->each(function (Activity $activity) {
        $attributes = $activity?->properties['attributes'] ?? [];
        $old = $activity?->properties['old'] ?? [];

        expect($attributes)->not->toHaveKey('password');
        expect($old)->not->toHaveKey('password');
    });
});

it('creates activity log when user is soft deleted', function () {
    $user = User::factory()->create();

    $user->delete();

    $activity = Activity::query()
        ->where('subject_type', User::class)
        ->where('subject_id', $user->id)
        ->where('event', 'deleted')
        ->first();

    expect($activity)->not->toBeNull();
    expect($activity?->log_name)->toBe('user');
});

it('creates activity log when user is restored', function () {
    $user = User::factory()->create();
    $user->delete();

    $user->restore();

    $activity = Activity::query()
        ->where('subject_type', User::class)
        ->where('subject_id', $user->id)
        ->where('event', 'restored')
        ->first();

    expect($activity)->not->toBeNull();
    expect($activity?->log_name)->toBe('user');
});

it('renders the activity logs page for authorized user', function () {
    $this->withoutVite();
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    actingAs($admin)
        ->get(route('activity-logs'))
        ->assertSuccessful();
});

it('unauthorized user cannot access activity logs page', function () {
    $salesman = User::factory()->create();
    $salesman->assignRole(RolesEnum::SALESMAN);

    actingAs($salesman)
        ->getJson(route('activity-logs'))
        ->assertForbidden();
});

/**
 * Check the complete stored entry without rendering synthetic secrets on failure.
 *
 * @param  iterable<Activity>  $entries
 * @param  list<string>  $secrets
 */
function expectUserAuditSecretsAbsent(iterable $entries, array $secrets): void
{
    foreach ($entries as $entry) {
        $payload = json_encode([$entry->description, $entry->properties], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        foreach ($secrets as $secret) {
            expect(str_contains($payload, $secret))->toBeFalse();
        }
    }
}

function containsPasswordReplacementFact(mixed $value): bool
{
    if ($value instanceof Collection) {
        $value = $value->all();
    }
    if (! is_array($value)) {
        return false;
    }
    foreach ($value as $key => $child) {
        if ($key === 'password_changed' && $child === true) {
            return true;
        }
        if (containsPasswordReplacementFact($child)) {
            return true;
        }
    }

    return false;
}

it('protects every direct and service creation entry while retaining safe context', function (string $writer) {
    $plain = 'SyntheticCreateSecret#37';
    $token = 'SyntheticNestedTokenCreate37';
    $data = [
        'first_name' => 'SyntheticSafeName',
        'last_name' => 'Account',
        'email' => 'audit-create@example.test',
        'username' => 'audit-create',
        'status' => 'active',
        'password' => $plain,
        'additional_properties' => json_encode(['status' => 'safe-context', 'nested' => [['remember_token' => $token]]], JSON_THROW_ON_ERROR),
    ];
    $user = $writer === 'service' ? app(UserService::class)->create($data) : User::create($data);
    $entries = Activity::query()->where('subject_type', User::class)->where('subject_id', $user->id)->get();

    expect($entries->where('event', 'created'))->not->toBeEmpty();
    if ($writer === 'service') {
        expect($entries->where('log_name', 'users'))->not->toBeEmpty();
    }
    expectUserAuditSecretsAbsent($entries, [$plain, $user->getRawOriginal('password'), $token]);
    $payload = json_encode($entries->pluck('properties'), JSON_THROW_ON_ERROR);
    expect($payload)->toContain('SyntheticSafeName');
    expect(containsPasswordReplacementFact($entries->map(fn (Activity $entry) => [$entry->description, $entry->properties])))->toBeFalse();
})->with(['model', 'service']);

it('retains a value-free password replacement fact and safe changes for every writer', function (string $writer, bool $mixed) {
    $oldPlain = 'SyntheticOldSecret#37';
    $newPlain = 'SyntheticNewSecret#37';
    $oldToken = 'SyntheticOldNestedToken37';
    $newToken = 'SyntheticNewNestedToken37';
    $user = User::factory()->create([
        'first_name' => 'BeforeSafeName',
        'password' => $oldPlain,
        'additional_properties' => json_encode(['status' => 'before-safe', 'items' => [['token' => $oldToken]]], JSON_THROW_ON_ERROR),
    ]);
    $oldHash = $user->getRawOriginal('password');
    $lastId = Activity::query()->max('id') ?? 0;
    $changes = ['password' => $newPlain];
    if ($mixed) {
        $changes['first_name'] = 'AfterSafeName';
        $changes['additional_properties'] = json_encode(['status' => 'after-safe', 'items' => [['token' => $newToken]]], JSON_THROW_ON_ERROR);
    }
    if ($writer === 'service') {
        app(UserService::class)->update($user, $changes);
    } else {
        $user->update($changes);
    }
    $entries = Activity::query()->where('subject_type', User::class)->where('subject_id', $user->id)->where('id', '>', $lastId)->get();
    expect($entries)->not->toBeEmpty();
    expect($entries->where('log_name', 'user'))->not->toBeEmpty();
    if ($writer === 'service') {
        expect($entries->where('log_name', 'users'))->not->toBeEmpty();
    }
    $freshUser = $user->fresh();
    if ($freshUser === null) {
        throw new RuntimeException('Expected the updated user to exist.');
    }
    expectUserAuditSecretsAbsent($entries, [$oldPlain, $newPlain, $oldHash, $freshUser->getRawOriginal('password'), $oldToken, $newToken]);
    $payload = json_encode($entries->map(fn (Activity $entry) => [$entry->description, $entry->properties]), JSON_THROW_ON_ERROR);
    expect(containsPasswordReplacementFact($entries->map(fn (Activity $entry) => [$entry->description, $entry->properties])))->toBeTrue();
    if ($mixed) {
        expect($payload)->toContain('BeforeSafeName', 'AfterSafeName');
    }
})->with([
    'model password only' => ['model', false],
    'model mixed' => ['model', true],
    'service password only' => ['service', false],
    'service mixed' => ['service', true],
]);

it('does not describe an ordinary service update as a password replacement', function () {
    $user = User::factory()->create(['first_name' => 'BeforeOrdinary']);
    $lastId = Activity::query()->max('id') ?? 0;
    app(UserService::class)->update($user, ['first_name' => 'AfterOrdinary']);
    $entries = Activity::query()->where('subject_type', User::class)->where('subject_id', $user->id)->where('id', '>', $lastId)->get();
    expect($entries->where('log_name', 'user'))->not->toBeEmpty();
    expect($entries->where('log_name', 'users'))->not->toBeEmpty();
    $payload = json_encode($entries->map(fn (Activity $entry) => [$entry->description, $entry->properties]), JSON_THROW_ON_ERROR);
    expect($payload)->toContain('BeforeOrdinary', 'AfterOrdinary');
    expect(containsPasswordReplacementFact($entries->map(fn (Activity $entry) => [$entry->description, $entry->properties])))->toBeFalse();
});
