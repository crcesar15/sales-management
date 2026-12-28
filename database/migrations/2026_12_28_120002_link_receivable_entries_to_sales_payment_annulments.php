<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_receivable_entries', function (Blueprint $table): void {
            $table->foreignId('sales_payment_annulment_id')->nullable()->unique('receivable_payment_annulment_unique')
                ->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Unlinking payment annulments would destroy financial history. Use a forward migration.');
    }
};
