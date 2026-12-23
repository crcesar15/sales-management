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
            $table->foreignId('receipt_reassignment_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Unlinking receivable entries would destroy correction evidence. Use a forward migration.');
    }
};
