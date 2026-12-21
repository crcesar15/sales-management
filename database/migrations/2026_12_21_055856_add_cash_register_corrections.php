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
            $table->unsignedTinyInteger('opening_precision')->nullable();
            $table->json('closing_snapshot')->nullable();
        });

        Schema::table('cash_register_movements', function (Blueprint $table): void {
            $table->unsignedTinyInteger('monetary_precision')->nullable();
        });

        Schema::create('cash_register_corrections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cash_register_shift_id')->constrained('cash_register_shifts', indexName: 'crc_shift_fk')->restrictOnDelete();
            $table->foreignId('movement_id')->nullable()->constrained('cash_register_movements', indexName: 'crc_movement_fk')->restrictOnDelete();
            $table->foreignId('previous_id')->nullable()->constrained('cash_register_corrections', indexName: 'crc_previous_fk')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users', indexName: 'crc_actor_fk')->restrictOnDelete();
            $table->uuid('request_id');
            $table->char('request_hash', 64);
            $table->enum('mode', ['open', 'historical']);
            $table->enum('action', ['replace', 'annul']);
            $table->enum('type', ['cash_in', 'cash_out'])->nullable();
            $table->decimal('amount', 16, 6)->nullable();
            $table->text('reason');
            $table->unsignedTinyInteger('original_precision')->nullable();
            $table->text('precision_evidence')->nullable();
            $table->timestamps();

            $table->unique(['cash_register_shift_id', 'request_id'], 'crc_shift_request_unique');
            $table->unique('previous_id', 'crc_previous_unique');
            $table->index('movement_id', 'crc_movement_index');
            $table->index('actor_id', 'crc_actor_index');
        });
    }

    public function down(): void
    {
        throw new LogicException('Dropping correction history or snapshots could destroy financial evidence. Use a forward migration.');
    }
};
