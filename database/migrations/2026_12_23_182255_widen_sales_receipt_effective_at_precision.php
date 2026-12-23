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
        // SQLite already stores fractional date-time text without a precision constraint.
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('sales_order_payments', function (Blueprint $table): void {
            $table->dateTime('effective_at', precision: 6)->nullable()->change();
        });
    }

    public function down(): void
    {
        throw new LogicException('Narrowing receipt timestamps would discard financial evidence. Use a forward migration.');
    }
};
