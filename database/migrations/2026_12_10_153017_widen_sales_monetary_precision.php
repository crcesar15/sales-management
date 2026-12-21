<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SQLite already declares DECIMAL as NUMERIC; rebuilding tables could lose triggers or affect foreign keys.
        $widen = DB::connection()->getDriverName() !== 'sqlite';

        Schema::table('sales_orders', function (Blueprint $table) use ($widen): void {
            if ($widen) {
                $table->decimal('sub_total', 16, 6)->default(0)->change();
                $table->decimal('discount_value', 14, 6)->default(0)->change();
                $table->decimal('discount', 16, 6)->default(0)->change();
                $table->decimal('tax_amount', 16, 6)->default(0)->change();
                $table->decimal('total', 16, 6)->default(0)->change();
            }

            $table->unsignedTinyInteger('monetary_precision')->nullable();
            $table->text('tax_rate_snapshot')->nullable();
        });

        Schema::table('sales_order_payments', function (Blueprint $table) use ($widen): void {
            if ($widen) {
                $table->decimal('amount', 16, 6)->change();
                $table->decimal('tendered_amount', 16, 6)->nullable()->change();
                $table->decimal('change_amount', 16, 6)->default(0)->change();
            }

            $table->unsignedTinyInteger('monetary_precision')->nullable();
            $table->decimal('received_amount', 16, 6)->nullable();
            $table->decimal('settlement_rounding', 16, 6)->nullable();
            $table->decimal('excess_amount', 16, 6)->nullable();
        });

        if (! $widen) {
            return;
        }

        Schema::table('sales_order_items', function (Blueprint $table): void {
            $table->decimal('unit_price', 16, 6)->change();
            $table->decimal('line_discount', 16, 6)->default(0)->change();
            $table->decimal('line_total', 16, 6)->change();
            $table->decimal('net_sales_amount', 16, 6)->nullable()->change();
        });

        Schema::table('cash_register_shifts', function (Blueprint $table): void {
            $table->decimal('opening_balance', 16, 6)->default(0)->change();
            $table->decimal('closing_balance', 16, 6)->nullable()->change();
            $table->decimal('expected_closing', 16, 6)->nullable()->change();
            $table->decimal('difference', 16, 6)->nullable()->change();
        });

        Schema::table('cash_register_movements', function (Blueprint $table): void {
            $table->decimal('amount', 16, 6)->change();
        });

        Schema::table('customer_receivable_entries', function (Blueprint $table): void {
            $table->decimal('amount', 16, 6)->change();
        });
    }

    public function down(): void
    {
        throw new LogicException('Narrowing monetary columns or dropping snapshots could destroy financial evidence. Use a forward migration.');
    }
};
