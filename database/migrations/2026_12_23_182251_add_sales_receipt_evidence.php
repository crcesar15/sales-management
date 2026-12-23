<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_order_payments', function (Blueprint $table): void {
            // An older registration is not proof of when or where money was received.
            $table->dateTime('effective_at')->nullable()->index();
            $table->date('effective_business_date')->nullable();
            $table->foreignId('receiving_store_id')->nullable()->constrained('stores')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Dropping receipt evidence would destroy financial history. Use a forward migration.');
    }
};
