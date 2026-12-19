<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('must_change_password')->default(false);
        });
    }

    public function down(): void
    {
        // Preserve pending password state; recovery requires a forward fix.
        throw new RuntimeException('Rolling back the mandatory password change state is not supported.');
    }
};
