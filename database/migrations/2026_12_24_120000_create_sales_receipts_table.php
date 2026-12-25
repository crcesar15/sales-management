<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_receipts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('operation_id')->unique();
            $table->char('operation_fingerprint', 64);
            $table->foreignId('sales_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_register_shift_id')->constrained()->restrictOnDelete();
            $table->foreignId('receiving_store_id')->constrained('stores')->restrictOnDelete();
            $table->foreignId('sales_order_payment_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->enum('payment_method', ['cash', 'qr']);
            $table->decimal('received_amount', 16, 6);
            $table->decimal('settlement_rounding', 16, 6);
            $table->decimal('excess_amount', 16, 6);
            $table->unsignedTinyInteger('monetary_precision');
            $table->date('effective_business_date');
            $table->dateTime('effective_at', precision: 6)->nullable();
            $table->dateTime('registered_at', precision: 6);
            $table->decimal('tendered_amount', 16, 6)->nullable();
            $table->decimal('change_amount', 16, 6)->nullable();
            $table->string('reference', 255)->nullable();
            $table->dateTime('confirmed_at', precision: 6)->nullable();

            $table->index('sales_order_id');
            $table->index('user_id');
            $table->index('cash_register_shift_id');
            $table->index('receiving_store_id');
        });
    }

    public function down(): void
    {
        throw new LogicException('Dropping sales receipts would destroy financial evidence. Use a forward migration.');
    }
};
