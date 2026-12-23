<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('batches', function (Blueprint $table): void {
            $table->foreignId('expiry_transition_version')->nullable()->constrained('business_timezone_transitions', 'version');
            $table->index('expiry_date');
        });
    }

    public function down(): void
    {
        throw new LogicException('Dropping lot expiry transition evidence could restore expired stock eligibility. Use a forward migration.');
    }
};
