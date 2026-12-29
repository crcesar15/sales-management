<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_payment_replacements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('root_payment_id')->constrained('sales_order_payments')->restrictOnDelete();
            $table->foreignId('predecessor_payment_id')->unique()->constrained('sales_order_payments')->restrictOnDelete();
            $table->foreignId('replacement_payment_id')->unique()->constrained('sales_order_payments')->restrictOnDelete();
            $table->foreignId('sales_receipt_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_register_shift_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->uuid('operation_id')->unique();
            $table->unsignedInteger('version');
            $table->unique(['root_payment_id', 'version'], 'payment_replacement_root_version_unique');
            $table->enum('mode', ['open', 'historical']);
            $table->text('reason');
            $table->text('evidence');
            $table->timestamp('created_at', 6);
        });
    }

    public function down(): void
    {
        throw new LogicException('Dropping payment replacements would destroy financial history. Use a forward migration.');
    }
};
