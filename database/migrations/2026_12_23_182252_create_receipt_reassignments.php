<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipt_reassignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('receipt_id')->unique()->constrained('sales_order_payments')->restrictOnDelete();
            $table->foreignId('source_sales_order_id')->constrained('sales_orders')->restrictOnDelete();
            $table->foreignId('target_sales_order_id')->constrained('sales_orders')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('reason', 1000);
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        throw new LogicException('Dropping receipt reassignments would destroy correction history. Use a forward migration.');
    }
};
