<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Optional upper limit (taka) for the prepaid discount. Empty = no limit, as before. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payment_settings', 'instant_discount_max')) {
            Schema::table('payment_settings', fn (Blueprint $table) => $table->decimal('instant_discount_max', 10, 2)->nullable()->after('instant_discount_value'));
        }
    }

    public function down(): void
    {
        Schema::table('payment_settings', fn (Blueprint $table) => $table->dropColumn('instant_discount_max'));
    }
};
