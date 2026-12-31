<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Database\Connection;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\Process\Process;

require_once __DIR__ . '/Support/audit-access-concurrency-bootstrap.php';

/** @param array<string, mixed> $parameters */
function auditConcurrencyRequest(User $user, string $method, string $route, array $parameters = []): Process
{
    $script = <<<'PHP'
        require 'vendor/autoload.php';
        require 'tests/Integration/Support/audit-access-concurrency-bootstrap.php';
        auditConcurrencyDatabase();
        $user = \App\Models\User::query()->findOrFail((int) $argv[1]);
        app('auth')->guard('web')->setUser($user);
        $request = \Illuminate\Http\Request::create($argv[3], $argv[2], json_decode($argv[4], true, flags: JSON_THROW_ON_ERROR), server: ['HTTP_ACCEPT' => 'application/json']);
        if ($argv[2] === 'GET') {
            $request->headers->set('X-Inertia', 'true');
            $request->headers->set('X-Inertia-Version', (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version($request));
        }
        $kernel = app(\Illuminate\Contracts\Http\Kernel::class);
        $response = $kernel->handle($request);
        echo json_encode(['status' => $response->getStatusCode(), 'body' => json_decode((string) $response->getContent(), true)], JSON_THROW_ON_ERROR);
        $kernel->terminate($request, $response);
        PHP;

    return new Process([PHP_BINARY, '-r', $script, (string) $user->id, $method, $route, json_encode($parameters, JSON_THROW_ON_ERROR)], timeout: 20);
}

function auditConcurrencyWaits(Connection $db, Process $request, string $lock, int $waiters): bool
{
    $deadline = microtime(true) + 8;
    do {
        if ($db->table('performance_schema.metadata_locks')->where('OBJECT_TYPE', 'USER LEVEL LOCK')
            ->where('OBJECT_NAME', $lock)->where('LOCK_STATUS', 'PENDING')->count() === $waiters) {
            return true;
        }
        if (! $request->isRunning()) {
            return false;
        }
        usleep(10_000);
    } while (microtime(true) < $deadline);

    return false;
}

it('coordinates overlapping role and user writes and attributes the resulting membership deltas', function () {
    if (getenv('AUD02_MYSQL_CONCURRENCY') !== '1') {
        $this->markTestSkipped('Requires the offline disposable AUD-02 MySQL fixture.');
    }
    $db = auditConcurrencyDatabase();
    $kernel = app(ConsoleKernel::class);
    expect($kernel->call('migrate', ['--force' => true]))->toBe(0);
    if (! Role::query()->exists()) {
        (new RoleSeeder)->run();
    }
    if (! Permission::query()->exists()) {
        (new PermissionSeeder)->run();
    }
    $roleEditor = User::factory()->create();
    $roleEditor->givePermissionTo(PermissionsEnum::ROLES_EDIT);
    $userEditor = User::factory()->create();
    $userEditor->givePermissionTo(PermissionsEnum::USERS_EDIT);
    $auditor = User::factory()->create();
    $auditor->givePermissionTo(PermissionsEnum::ACTIVITY_LOGS_VIEW);
    $member = User::factory()->create();
    $role = Role::create(['name' => 'Concurrent audit role ' . $member->id, 'guard_name' => 'web']);
    $retained = Role::create(['name' => 'Concurrent audit retained role ' . $member->id, 'guard_name' => 'web']);
    $member->assignRole($retained);
    $lock = 'sales:access-audit:' . mb_substr(hash('sha256', $db->getDatabaseName()), 0, 40);
    $roleWrite = auditConcurrencyRequest($roleEditor, 'PUT', route('roles.update', $role, false), ['name' => $role->name, 'users' => [$member->id]]);
    $userWrite = auditConcurrencyRequest($userEditor, 'PUT', route('api.v1.users.update', $member, false), [
        'first_name' => $member->first_name, 'last_name' => $member->last_name, 'email' => $member->email,
        'username' => $member->username, 'status' => 'active', 'roles' => [$retained->id],
    ]);
    expect((int) $db->scalar('SELECT GET_LOCK(?, 0)', [$lock], false))->toBe(1);
    try {
        $roleWrite->start();
        $roleWaited = auditConcurrencyWaits($db, $roleWrite, $lock, 1);
        if (! $roleWaited && ! $roleWrite->isRunning()) {
            // Distinguish a real uncoordinated success from a broken worker.
            $roleResult = json_decode($roleWrite->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            expect($roleResult['status'])->toBe(302);
        }
        expect($roleWaited)->toBeTrue();
        $userWrite->start();
        expect(auditConcurrencyWaits($db, $userWrite, $lock, 2))->toBeTrue();
    } finally {
        $db->scalar('SELECT RELEASE_LOCK(?)', [$lock], false);
        foreach ([$roleWrite, $userWrite] as $write) {
            if ($write->isStarted()) {
                $write->wait();
            }
        }
    }
    expect(json_decode($roleWrite->getOutput(), true, flags: JSON_THROW_ON_ERROR)['status'])->toBe(302);
    expect(json_decode($userWrite->getOutput(), true, flags: JSON_THROW_ON_ERROR)['status'])->toBe(200);
    $finalRoles = $member->roles()->pluck('roles.id')->sort()->values()->all();
    expect($finalRoles)->toBe(in_array($role->id, $finalRoles, true) ? [$role->id, $retained->id] : [$retained->id]);
    $listing = auditConcurrencyRequest($auditor, 'GET', route('activity-logs', ['filter' => 'access_administration'], false));
    $listing->mustRun();
    $response = json_decode($listing->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    expect($response['status'])->toBe(200);
    $rows = $response['body']['props']['activityLogs']['data'];
    if (! is_array($rows)) {
        throw new RuntimeException('Expected the audit listing to contain data rows.');
    }
    $events = collect($rows);
    $roleEvent = $events->where('subject_id', $role->id)->firstWhere('event', 'access_role_updated');
    $userEvent = $events->where('subject_id', $member->id)->firstWhere('event', 'access_user_roles_changed');
    expect($roleEvent['causer']['id'])->toBe($roleEditor->id)->and($roleEvent['access_context']['members_added'])->toBe([$member->id]);
    if (in_array($role->id, $finalRoles, true)) {
        expect($userEvent)->toBeNull(); // The user update won the lock first, before the role was added.
    } else {
        expect($userEvent['causer']['id'])->toBe($userEditor->id)->and($userEvent['access_context']['roles_removed'])->toBe([$role->id]);
    }
});
