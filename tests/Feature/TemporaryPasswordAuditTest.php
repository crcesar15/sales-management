<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\RolesEnum;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;

function withTemporaryPasswordAuditFixture(Closure $check): void
{
    $originalName = config('database.default');
    $original = DB::connection($originalName);

    // Never touch the RefreshDatabase transaction: clone its disposable SQLite fixture.
    expect(config("database.connections.{$originalName}.driver"))->toBe('sqlite')
        ->and(config("database.connections.{$originalName}.database"))->toBe(':memory:')
        ->and($original->transactionLevel())->toBe(1)
        ->and($original->getPdo()->inTransaction())->toBeTrue();

    $fixtureName = 'temporary_password_audit_memory';
    config(["database.connections.{$fixtureName}" => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => true,
    ]]);

    $fixture = DB::connection($fixtureName);
    $fixturePdo = $fixture->getPdo();
    $sourcePdo = $original->getPdo();
    $fixturePdo->exec('PRAGMA foreign_keys = OFF');

    $schemaQuery = $sourcePdo->query("SELECT type, name, sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY CASE type WHEN 'table' THEN 0 WHEN 'index' THEN 1 ELSE 2 END");
    if ($schemaQuery === false) {
        throw new RuntimeException('Could not read the disposable fixture schema.');
    }
    $objects = $schemaQuery->fetchAll(PDO::FETCH_ASSOC);
    foreach ($objects as $object) {
        $fixturePdo->exec($object['sql']);
    }
    foreach ($objects as $object) {
        if ($object['type'] !== 'table') {
            continue;
        }
        $table = '"' . str_replace('"', '""', $object['name']) . '"';
        $rowsQuery = $sourcePdo->query("SELECT * FROM {$table}");
        if ($rowsQuery === false) {
            throw new RuntimeException('Could not read the disposable fixture rows.');
        }
        $rows = $rowsQuery->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $columns = implode(', ', array_map(fn (int|string $column): string => '"' . str_replace('"', '""', (string) $column) . '"', array_keys($row)));
            $placeholders = implode(', ', array_fill(0, count($row), '?'));
            $statement = $fixturePdo->prepare("INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})");
            if ($statement === false) {
                throw new RuntimeException('Could not prepare the disposable fixture insert.');
            }
            $statement->execute(array_values($row));
        }
    }
    $fixturePdo->exec('PRAGMA foreign_keys = ON');

    $originalManager = app('db.transactions');
    $manager = new DatabaseTransactionsManager;
    $fixture->setTransactionManager($manager);
    app()->instance('db.transactions', $manager);
    DB::setDefaultConnection($fixtureName);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    try {
        $check($fixture, $fixturePdo, $fixtureName);
    } finally {
        DB::setDefaultConnection($originalName);
        app()->instance('db.transactions', $originalManager);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::purge($fixtureName);
    }
}

it('records one secret-free security event after an administrative password replacement commits', function () {
    withTemporaryPasswordAuditFixture(function (Connection $fixture, PDO $fixturePdo, string $fixtureName): void {
        $admin = User::factory()->create();
        $admin->assignRole(RolesEnum::SALESMAN);
        $admin->givePermissionTo(PermissionsEnum::USERS_EDIT);
        $oldPassword = 'SyntheticOldPassword#36';
        $newPassword = 'SyntheticNewPassword#36';
        $target = User::factory()->create(['password' => $oldPassword]);
        $target->assignRole(RolesEnum::SALESMAN);
        $oldHash = $target->getRawOriginal('password');
        $rememberToken = $target->getRawOriginal('remember_token');
        $lastId = Activity::query()->max('id') ?? 0;
        $rootCommits = 0;
        $dispatcher = $fixture->getEventDispatcher();
        if ($dispatcher === null) {
            throw new RuntimeException('The disposable fixture has no database event dispatcher.');
        }
        $dispatcher->listen(TransactionCommitted::class, function (TransactionCommitted $event) use ($fixtureName, &$rootCommits): void {
            if ($event->connectionName === $fixtureName && $event->connection->transactionLevel() === 0) {
                $rootCommits++;
            }
        });

        expect($fixture->transactionLevel())->toBe(0)
            ->and($fixturePdo->inTransaction())->toBeFalse();

        $response = $this->actingAs($admin)->withServerVariables(['REMOTE_ADDR' => '192.0.2.36'])
            ->putJson(route('api.v1.users.update', $target), [
                'first_name' => $target->first_name,
                'last_name' => $target->last_name,
                'email' => $target->email,
                'username' => $target->username,
                'status' => 'active',
                'password' => $newPassword,
                'password_confirmation' => $newPassword,
            ]);

        $response->assertOk();
        $target->refresh();
        expect(Hash::check($newPassword, $target->getRawOriginal('password')))->toBeTrue()
            ->and(Hash::check($oldPassword, $target->getRawOriginal('password')))->toBeFalse()
            ->and($rootCommits)->toBeGreaterThan(0)
            ->and($fixture->transactionLevel())->toBe(0)
            ->and($fixturePdo->inTransaction())->toBeFalse();

        $entries = Activity::query()->where('id', '>', $lastId)->get();
        $securityEvents = $entries->where('log_name', 'auth')
            ->where('event', 'password_changed');
        expect($securityEvents)->toHaveCount(1);
        $event = $securityEvents->first();
        if ($event === null) {
            throw new RuntimeException('Expected the canonical security event.');
        }
        expect($event->subject_type)->toBe(User::class)
            ->and($event->subject_id)->toBe($target->id)
            ->and($event->causer_type)->toBe(User::class)
            ->and($event->causer_id)->toBe($admin->id)
            ->and($event->properties['source'] ?? null)->toBe('admin_replacement')
            ->and($event->properties['client_ip'] ?? null)->toBe('192.0.2.36');

        $secrets = [$oldPassword, $newPassword, $oldHash, $target->getRawOriginal('password'), $rememberToken];
        foreach ($secrets as $secret) {
            if (! is_string($secret) || $secret === '') {
                throw new RuntimeException('Expected every synthetic credential fixture to be a nonempty string.');
            }
        }
        foreach ($entries as $entry) {
            $payload = json_encode([$entry->description, $entry->properties], JSON_THROW_ON_ERROR);
            foreach ($secrets as $secret) {
                expect(str_contains($payload, $secret))->toBeFalse();
            }
        }
        $auditor = User::factory()->create();
        $auditor->assignRole(RolesEnum::SALESMAN);
        $auditor->givePermissionTo(PermissionsEnum::ACTIVITY_LOGS_VIEW);
        $version = app(HandleInertiaRequests::class)->version(request()) ?? '';
        $projection = $this->actingAs($auditor)->get(route('activity-logs', ['filter' => 'auth']), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
        ]);
        $projection->assertOk()->assertJsonFragment(['id' => $event->id]);
        $responseContent = $response->getContent();
        $projectionContent = $projection->getContent();
        if (! is_string($responseContent) || ! is_string($projectionContent)) {
            throw new RuntimeException('Expected response bodies for the secret checks.');
        }
        foreach ($secrets as $secret) {
            expect(str_contains($responseContent, $secret))->toBeFalse()
                ->and(str_contains($projectionContent, $secret))->toBeFalse();
        }
    });
});

it('records and safely projects the committed account-holder credential change', function (string $source) {
    withTemporaryPasswordAuditFixture(function (Connection $fixture, PDO $fixturePdo, string $fixtureName) use ($source): void {
        $oldPassword = 'SyntheticAuditOwnOld#36';
        $newPassword = 'SyntheticAuditOwnNew#36';
        $target = User::factory()->create(['password' => $oldPassword]);
        $target->assignRole(RolesEnum::SALESMAN);
        DB::table('users')->where('id', $target->id)->update(['must_change_password' => true]);
        $target->refresh();
        $oldHash = $target->getRawOriginal('password');
        $tokenSecret = $target->getRawOriginal('remember_token');
        $lastId = Activity::query()->max('id') ?? 0;
        $rootCommits = 0;
        $dispatcher = $fixture->getEventDispatcher();
        if ($dispatcher === null) {
            throw new RuntimeException('The disposable fixture has no database event dispatcher.');
        }
        $dispatcher->listen(TransactionCommitted::class, function (TransactionCommitted $event) use ($fixtureName, &$rootCommits): void {
            if ($event->connectionName === $fixtureName && $event->connection->transactionLevel() === 0) {
                $rootCommits++;
            }
        });
        expect($fixture->transactionLevel())->toBe(0)
            ->and($fixturePdo->inTransaction())->toBeFalse();

        if ($source === 'own_change') {
            $response = $this->actingAs($target)->withServerVariables(['REMOTE_ADDR' => '192.0.2.36'])
                ->patch(route('password.change-required.update'), [
                    'current_password' => $oldPassword,
                    'password' => $newPassword,
                    'password_confirmation' => $newPassword,
                ]);
        } else {
            $broker = Password::broker();
            if (! $broker instanceof PasswordBroker) {
                throw new RuntimeException('Expected the configured Laravel password broker.');
            }
            $recoveryToken = $broker->createToken($target);
            $response = $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.36'])
                ->post(route('password.reset.update'), [
                    'email' => $target->email,
                    'token' => $recoveryToken,
                    'password' => $newPassword,
                    'password_confirmation' => $newPassword,
                ]);
        }
        $response->assertRedirect()->assertSessionHasNoErrors();
        $target->refresh();
        expect(Hash::check($newPassword, $target->getRawOriginal('password')))->toBeTrue()
            ->and(Hash::check($oldPassword, $target->getRawOriginal('password')))->toBeFalse()
            ->and((bool) $target->getAttribute('must_change_password'))->toBeFalse()
            ->and($rootCommits)->toBeGreaterThan(0)
            ->and($fixture->transactionLevel())->toBe(0)
            ->and($fixturePdo->inTransaction())->toBeFalse();

        $entries = Activity::query()->where('id', '>', $lastId)->get();
        $events = $entries->where('log_name', 'auth')->where('event', 'password_changed');
        expect($events)->toHaveCount(1);
        $event = $events->first();
        if ($event === null) {
            throw new RuntimeException('Expected the canonical security event.');
        }
        expect($event->subject_type)->toBe(User::class)
            ->and($event->subject_id)->toBe($target->id)
            ->and($event->properties['source'] ?? null)->toBe($source)
            ->and($event->properties['client_ip'] ?? null)->toBe('192.0.2.36')
            ->and($event->causer_type)->toBe($source === 'own_change' ? User::class : null)
            ->and($event->causer_id)->toBe($source === 'own_change' ? $target->id : null);

        $auditor = User::factory()->create();
        $auditor->assignRole(RolesEnum::SALESMAN);
        $auditor->givePermissionTo(PermissionsEnum::ACTIVITY_LOGS_VIEW);
        $version = app(HandleInertiaRequests::class)->version(request()) ?? '';
        $projection = $this->actingAs($auditor)->get(route('activity-logs', ['filter' => 'auth']), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
        ]);
        $projection->assertOk()->assertJsonFragment(['id' => $event->id]);
        $responseContent = $response->getContent();
        $projectionContent = $projection->getContent();
        if (! is_string($responseContent) || ! is_string($projectionContent)) {
            throw new RuntimeException('Expected response bodies for the secret checks.');
        }
        $secrets = [$oldPassword, $newPassword, $oldHash, $target->getRawOriginal('password'), $tokenSecret];
        if (isset($recoveryToken)) {
            $secrets[] = $recoveryToken;
        }
        foreach ($secrets as $secret) {
            if (! is_string($secret) || $secret === '') {
                throw new RuntimeException('Expected every synthetic credential fixture to be a nonempty string.');
            }
            expect(str_contains($responseContent, $secret))->toBeFalse()
                ->and(str_contains($projectionContent, $secret))->toBeFalse();
            foreach ($entries as $entry) {
                $payload = json_encode([$entry->description, $entry->properties], JSON_THROW_ON_ERROR);
                expect(str_contains($payload, $secret))->toBeFalse();
            }
        }
    });
})->with(['own_change', 'email_recovery']);
