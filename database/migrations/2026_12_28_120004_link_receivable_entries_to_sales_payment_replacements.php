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
            $table->foreignId('sales_payment_replacement_id')->nullable()
                ->constrained(indexName: 'receivable_payment_replacement_fk')->restrictOnDelete();
            $table->unique(['sales_payment_replacement_id', 'type'], 'receivable_payment_replacement_type_unique');
        });
    }

    public function down(): void
    {
        throw new LogicException('Unlinking payment replacements would destroy financial history. Use a forward migration.');
    }
};
