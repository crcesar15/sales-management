<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_identity_locks', function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedTinyInteger('token');
        });

        DB::table('store_identity_locks')->insert(['id' => 1, 'token' => 0]);
    }

    public function down(): void
    {
        Schema::dropIfExists('store_identity_locks');
    }
};
