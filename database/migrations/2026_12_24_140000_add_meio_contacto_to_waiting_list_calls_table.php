<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('waiting_list_calls', function (Blueprint $table) {
            // Como o contacto com o doente foi feito (Telefone, SMS, Email, Carta...)
            $table->string('meio_contacto')->nullable()->after('secretaria_em');
        });
    }

    public function down(): void
    {
        Schema::table('waiting_list_calls', function (Blueprint $table) {
            $table->dropColumn('meio_contacto');
        });
    }
};
