<?php

declare(strict_types=1);

use App\Enums\RolesEnum;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\Batch;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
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
$admin = User::factory()->create(['username' => 'browser-admin', 'first_name' => 'Browser', 'last_name' => 'Admin', 'theme' => 'dark']);
$admin->assignRole(RolesEnum::ADMIN->value);
$dates = ['created_at' => '2025-01-01 00:00:00', 'updated_at' => '2025-01-01 00:00:00'];
MeasurementUnit::factory()->create(['name' => 'Browser Metre', 'abbreviation' => 'BM'] + $dates);
MeasurementUnit::factory()->trashed()->create(['name' => 'Browser Archived', 'abbreviation' => 'BA'] + $dates);

if (getenv('PW_TIMEZONE_FIXTURE') === '1') {
    (new SettingsSeeder)->run();
    (require __DIR__ . '/timezone-fixtures.php')($admin);
}

if (getenv('PW_NAVIGATION_RETURN_FIXTURE') === '1') {
    $store = Store::factory()->create(['name' => 'Browser Return Store', 'code' => 'VIS03', 'status' => 'active']);
    $product = Product::factory()->create(['name' => 'Browser Return Product', 'status' => 'active']);
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id, 'identifier' => 'VIS03-ORIGINAL', 'price' => 10, 'status' => 'active',
    ]);
    $order = SalesOrder::factory()->create([
        'store_id' => $store->id, 'user_id' => $admin->id,
        'status' => SalesOrderStatus::FULFILLED->value, 'payment_status' => SalesOrderPaymentStatus::PENDING->value,
        'fulfilled_at' => '2025-02-12 12:00:00', 'sub_total' => 100, 'total' => 100, 'tax_amount' => 0,
    ]);
    SalesOrderItem::factory()->create([
        'sales_order_id' => $order->id, 'product_variant_id' => $variant->id,
        'quantity' => 10, 'unit_price' => 10, 'line_total' => 100, 'net_sales_amount' => 100,
    ]);
    Batch::factory()->create([
        'product_variant_id' => $variant->id, 'store_id' => $store->id, 'reception_order_id' => null,
        'batch_identifier' => 'VIS03-RETURN-BATCH', 'status' => 'active', 'expiry_date' => null,
        'initial_quantity' => 20, 'remaining_quantity' => 10, 'sold_quantity' => 10,
        'missing_quantity' => 0, 'transferred_quantity' => 0,
    ]);
}
