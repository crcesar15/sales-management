<?php

declare(strict_types=1);

use App\Models\CashRegisterShift;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as TestCaseHelper;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

use function Pest\Laravel\postJson;

/** @return TestResponse<Illuminate\Http\Response> */
function reviewShiftCount(CashRegisterShift $shift, string $count, bool $exceptional = false, bool $pos = false): TestResponse
{
    return postJson($pos ? route('api.v1.pos.session.shift.closing-summary') : route('shifts.closing-summary', $shift), [
        'closing_balance' => $count,
        'exceptional' => $exceptional,
    ])->assertOk();
}

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature')
    ->beforeEach(function () {
        /** @var TestCaseHelper $test */
        $test = $this; // @phpstan-ignore-line

        $test->seed(RoleSeeder::class);
        $test->seed(PermissionSeeder::class);
    });
