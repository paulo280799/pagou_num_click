<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            // personalização do checkout; null = identidade padrão
            $table->string('checkout_logo_path')->nullable();
            $table->string('checkout_primary_color', 7)->nullable();
            $table->string('checkout_secondary_color', 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            $table->dropColumn(['checkout_logo_path', 'checkout_primary_color', 'checkout_secondary_color']);
        });
    }
};
