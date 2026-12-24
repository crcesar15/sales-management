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
            $table->string('origin')->nullable();
        });
    }

    public function down(): void
    {
        throw new LogicException('Dropping sale origins would discard historical evidence. Use a forward migration.');
    }
};
