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
            $table->uuid('admin_password_generation')->nullable();
        });
    }

    public function down(): void
    {
        // Preserve generations after cutover; recovery requires a forward fix.
        throw new RuntimeException('Rolling back the administrative password generation marker is not supported.');
    }
};
