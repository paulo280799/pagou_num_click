<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Segredo do webhook de saída passa a ser por conta. As contas que já existem recebem o WEBHOOK_SECRET atual do .env,
 * para nenhuma integração em funcionamento quebrar; contas criadas depois ganham um segredo próprio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            $table->text('webhook_secret')->nullable();
        });

        foreach (DB::table('configs')->pluck('id') as $id) {
            $secret = config('services.webhook_secret') ?: 'whsec_'.Str::random(40);

            // mesmo formato do cast `encrypted`
            DB::table('configs')->where('id', $id)->update(['webhook_secret' => Crypt::encryptString($secret)]);
        }
    }

    public function down(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            $table->dropColumn('webhook_secret');
        });
    }
};
