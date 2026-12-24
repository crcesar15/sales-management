<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancellation_cashier_status')->nullable();
        });
    }

    public function down(): void
    {
        throw new LogicException('Dropping exceptional cancellation fields would discard historical evidence. Use a forward migration.');
    }
};
