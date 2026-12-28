<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_payment_annulments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sales_order_payment_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('cash_register_shift_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->uuid('operation_id')->unique();
            $table->string('mode', 10);
            $table->unsignedInteger('expected_version');
            $table->text('reason');
            $table->timestamp('created_at', 6);
        });
    }

    public function down(): void
    {
        throw new LogicException('Dropping payment annulments would destroy financial history. Use a forward migration.');
    }
};
