<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_timezone_lock', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
        });

        Schema::create('business_timezone_transitions', function (Blueprint $table): void {
            $table->unsignedBigInteger('version')->primary();
            $table->string('old_timezone');
            $table->string('new_timezone');
            $table->dateTime('effective_at', precision: 6);
            // Keep the actor identifier even if the user or the audit entry is later removed.
            $table->unsignedBigInteger('actor_id');
            $table->index(['effective_at', 'version']);
        });

        Schema::table('cash_register_shifts', function (Blueprint $table): void {
            $table->index('status');
        });
    }

    public function down(): void
    {
        throw new LogicException('Dropping timezone history would destroy business-date evidence. Use a forward migration.');
    }
};
