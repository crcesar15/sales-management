<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->binary('normalized_name', 2304)->nullable();
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->binary('identifier_key', 200)->nullable();
            $table->binary('barcode_key', 400)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropColumn(['identifier_key', 'barcode_key']);
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('normalized_name');
        });
    }
};
