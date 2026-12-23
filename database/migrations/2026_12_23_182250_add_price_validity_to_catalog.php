<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog', function (Blueprint $table): void {
            $table->dateTime('price_confirmed_at', precision: 6)->nullable();
            $table->dateTime('price_expires_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        throw new LogicException('Dropping price validity would destroy confirmation and expiry evidence. Use a forward migration.');
    }
};
