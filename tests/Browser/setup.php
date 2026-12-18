<?php

declare(strict_types=1);

use App\Enums\RolesEnum;
use App\Models\MeasurementUnit;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

$root = getcwd();
if ($root === false || ! str_starts_with(basename($root), 'sales-browser-') || getenv('APP_BASE_PATH') !== $root || getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== $root . '/browser.sqlite') {
    throw new RuntimeException('Browser setup must run inside its temporary application root.');
}

require $root . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = realpath(getcwd() . '/browser.sqlite');
$connection = DB::connection();
$files = $connection->select('PRAGMA database_list');
if ($database === false || $connection->getDriverName() !== 'sqlite' || count($files) !== 1 || realpath($files[0]->file) !== $database) {
    throw new RuntimeException('Refusing to migrate: connection is not the new browser SQLite file.');
}
if (Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
(new RoleSeeder)->run();
(new PermissionSeeder)->run();
User::factory()->create(['username' => 'browser-admin', 'first_name' => 'Browser', 'last_name' => 'Admin', 'theme' => 'dark'])->assignRole(RolesEnum::ADMIN->value);
$dates = ['created_at' => '2025-01-01 00:00:00', 'updated_at' => '2025-01-01 00:00:00'];
MeasurementUnit::factory()->create(['name' => 'Browser Metre', 'abbreviation' => 'BM'] + $dates);
MeasurementUnit::factory()->trashed()->create(['name' => 'Browser Archived', 'abbreviation' => 'BA'] + $dates);
