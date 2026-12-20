<?php

declare(strict_types=1);

use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$migrationPath = __DIR__ . '/../../../database/migrations/2026_12_10_153017_widen_sales_monetary_precision.php';

it('compiles MariaDB widening without reducing integer capacity or changing defaults and nullability', function () use ($migrationPath) {
    config(['database.connections.precision_ddl' => ['driver' => 'mariadb', 'database' => 'synthetic']]);

    DB::usingConnection('precision_ddl', function () use ($migrationPath): void {
        $db = DB::connection();
        $db->setPdo(static fn () => throw new LogicException('The MariaDB DDL test must not connect to a server.'));
        $sql = array_column($db->pretend(static function () use ($migrationPath): void {
            (require $migrationPath)->up();
        }), 'query');

        $expected = [
            'sales_orders' => [
                'sub_total' => "decimal(16, 6) not null default '0'",
                'discount_value' => "decimal(14, 6) not null default '0'",
                'discount' => "decimal(16, 6) not null default '0'",
                'tax_amount' => "decimal(16, 6) not null default '0'",
                'total' => "decimal(16, 6) not null default '0'",
            ],
            'sales_order_items' => [
                'unit_price' => 'decimal(16, 6) not null',
                'line_discount' => "decimal(16, 6) not null default '0'",
                'line_total' => 'decimal(16, 6) not null',
                'net_sales_amount' => 'decimal(16, 6) null',
            ],
            'sales_order_payments' => [
                'amount' => 'decimal(16, 6) not null',
                'tendered_amount' => 'decimal(16, 6) null',
                'change_amount' => "decimal(16, 6) not null default '0'",
            ],
            'cash_register_shifts' => [
                'opening_balance' => "decimal(16, 6) not null default '0'",
                'closing_balance' => 'decimal(16, 6) null',
                'expected_closing' => 'decimal(16, 6) null',
                'difference' => 'decimal(16, 6) null',
            ],
            'cash_register_movements' => ['amount' => 'decimal(16, 6) not null'],
            'customer_receivable_entries' => ['amount' => 'decimal(16, 6) not null'],
        ];

        $changes = [];
        foreach ($expected as $table => $columns) {
            foreach ($columns as $column => $definition) {
                $changes[] = "alter table `$table` modify `$column` $definition";
            }
        }

        expect($sql)->toEqualCanonicalizing([
            ...$changes,
            'alter table `sales_orders` add `monetary_precision` tinyint unsigned null',
            'alter table `sales_orders` add `tax_rate_snapshot` text null',
            'alter table `sales_order_payments` add `monetary_precision` tinyint unsigned null',
            'alter table `sales_order_payments` add `received_amount` decimal(16, 6) null',
            'alter table `sales_order_payments` add `settlement_rounding` decimal(16, 6) null',
            'alter table `sales_order_payments` add `excess_amount` decimal(16, 6) null',
        ]);
    });
});

it('upgrades historical sales, payment, receivable and closed-shift rows without inventing evidence or losing constraints', function () use ($migrationPath) {
    config(['database.connections.precision_history' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'foreign_key_constraints' => true,
    ]]);

    $migrator = app(Migrator::class);
    $migrator->usingConnection('precision_history', function () use ($migrator, $migrationPath): void {
        $db = DB::connection();
        $migrator->getRepository()->createRepository();
        $migrator->run(array_values(array_filter(
            $migrator->getMigrationFiles([database_path('migrations')]),
            static fn (string $path): bool => strcmp(basename($path), basename($migrationPath)) < 0,
        )));

        $user = User::factory()->create();
        $store = Store::factory()->create();
        $customer = Customer::factory()->create();
        $register = CashRegister::factory()->for($store)->create();
        $variant = ProductVariant::factory()->for(Product::factory())->create();
        $shift = $db->table('cash_register_shifts')->insertGetId([
            'cash_register_id' => $register->id, 'user_id' => $user->id, 'status' => 'closed',
            'opening_balance' => '20.00', 'closing_balance' => '30.12', 'expected_closing' => '30.12',
            'difference' => '0.00', 'closed_at' => '2026-08-01 18:00:00',
        ]);
        $orderAttributes = ['customer_id' => $customer->id, 'user_id' => $user->id, 'store_id' => $store->id, 'cash_register_shift_id' => $shift];
        $order = $db->table('sales_orders')->insertGetId($orderAttributes + [
            'payment_status' => 'paid', 'sub_total' => '10.12', 'total' => '10.12',
        ]);
        $item = $db->table('sales_order_items')->insertGetId([
            'sales_order_id' => $order, 'product_variant_id' => $variant->id,
            'quantity' => 1, 'unit_price' => '10.12', 'line_total' => '10.12',
        ]);
        $paymentAttributes = ['user_id' => $user->id, 'payment_method' => 'cash', 'cash_register_shift_id' => $shift];
        $payment = $db->table('sales_order_payments')->insertGetId($paymentAttributes + [
            'sales_order_id' => $order, 'amount' => '10.12',
        ]);
        $db->table('cash_register_movements')->insert([
            'cash_register_shift_id' => $shift, 'user_id' => $user->id,
            'type' => 'cash_in', 'amount' => '10.12', 'reason' => 'Synthetic historical receipt',
        ]);
        $db->table('customer_receivable_entries')->insert([
            'customer_id' => $customer->id, 'sales_order_id' => $order, 'sales_order_payment_id' => $payment,
            'user_id' => $user->id, 'type' => 'payment', 'amount' => '10.12',
        ]);
        $db->statement("create trigger protect_closed_receipt before update of amount on sales_order_payments begin select raise(abort, 'historical receipt protected'); end");

        $tables = ['sales_orders', 'sales_order_items', 'sales_order_payments', 'cash_register_shifts', 'cash_register_movements', 'customer_receivable_entries'];
        $legacy = $constraints = [];
        foreach ($tables as $table) {
            $legacy[$table] = (array) $db->table($table)->first();
            $constraints[$table] = [Schema::getForeignKeys($table), Schema::getIndexes($table)];
        }

        $migrator->run([$migrationPath]);

        $newFields = [
            'sales_orders' => ['monetary_precision' => null, 'tax_rate_snapshot' => null],
            'sales_order_payments' => ['monetary_precision' => null, 'received_amount' => null, 'settlement_rounding' => null, 'excess_amount' => null],
        ];
        foreach ($tables as $table) {
            expect($db->table($table)->count())->toBe(1)
                ->and((array) $db->table($table)->first())->toBe($legacy[$table] + ($newFields[$table] ?? []))
                ->and([Schema::getForeignKeys($table), Schema::getIndexes($table)])->toBe($constraints[$table]);
        }

        expect($db->select('pragma foreign_key_check'))->toBeEmpty()
            ->and(fn () => $db->table('sales_order_items')->where('id', $item)->update(['sales_order_id' => $order + 1]))
            ->toThrow(QueryException::class, 'FOREIGN KEY constraint failed')
            ->and(fn () => $db->table('sales_order_payments')->where('id', $payment)->update(['amount' => 1]))
            ->toThrow(QueryException::class, 'historical receipt protected');
        expect($db->table('sales_order_items')->where('id', $item)->value('sales_order_id'))->toBe($order)
            ->and($db->table('sales_order_payments')->where('id', $payment)->value('amount'))->toBe(10.12);

        $newOrder = $db->table('sales_orders')->insertGetId($orderAttributes + [
            'total' => '10.125001', 'monetary_precision' => 0, 'tax_rate_snapshot' => '10.123456789012345678901234567890',
        ]);
        $newPayment = $db->table('sales_order_payments')->insertGetId($paymentAttributes + [
            'sales_order_id' => $newOrder, 'amount' => '10.125001', 'monetary_precision' => 2,
            'received_amount' => '10.13', 'settlement_rounding' => '0.004999', 'excess_amount' => '0',
        ]);
        expect((array) $db->table('sales_orders')->where('id', $newOrder)->first(['total', 'monetary_precision', 'tax_rate_snapshot']))
            ->toBe(['total' => 10.125001, 'monetary_precision' => 0, 'tax_rate_snapshot' => '10.123456789012345678901234567890'])
            ->and((array) $db->table('sales_order_payments')->where('id', $newPayment)->first(['amount', 'monetary_precision', 'received_amount', 'settlement_rounding', 'excess_amount']))
            ->toBe(['amount' => 10.125001, 'monetary_precision' => 2, 'received_amount' => 10.13, 'settlement_rounding' => 0.004999, 'excess_amount' => 0]);
    });
});
