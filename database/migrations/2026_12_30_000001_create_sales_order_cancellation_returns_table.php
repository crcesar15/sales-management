<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_order_cancellation_returns', function (Blueprint $table): void {
            $table->id();
            $table->uuid('operation_id')->unique();
            $table->foreignId('sales_order_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_register_shift_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('cash_amount', 16, 6);
            $table->decimal('qr_amount', 16, 6);
            $table->text('reason');
            $table->dateTime('recorded_at', precision: 6);

            $table->index('cash_register_shift_id');
        });
    }

    public function down(): void
    {
        throw new LogicException('Dropping cancellation returns would destroy financial evidence. Use a forward migration.');
    }
};
