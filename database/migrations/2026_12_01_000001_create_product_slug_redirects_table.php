<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_slug_redirects')) {
            Schema::create('product_slug_redirects', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id')->index();
                $table->string('old_slug', 255)->unique();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Intentionally empty: redirect history is never dropped automatically.
    }
};
