<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_register_shifts', function (Blueprint $table): void {
            $table->date('business_date')->nullable();
            $table->string('business_timezone')->nullable();
        });
    }

    public function down(): void
    {
        throw new LogicException('Dropping the opening business context would destroy financial evidence. Use a forward migration.');
    }
};
