<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Alargar o enum para permitir a conversão dos valores antigos
        Schema::table('slots', function (Blueprint $table) {
            $table->enum('tipo', ['programado', 'ambulatorio', 'urgente', 'bloco_central'])
                ->default('bloco_central')
                ->change();
        });

        DB::table('slots')
            ->whereIn('tipo', ['programado', 'urgente'])
            ->update(['tipo' => 'bloco_central']);

        Schema::table('slots', function (Blueprint $table) {
            $table->enum('tipo', ['bloco_central', 'ambulatorio'])
                ->default('bloco_central')
                ->change();
        });
    }

    public function down(): void
    {
        Schema::table('slots', function (Blueprint $table) {
            $table->enum('tipo', ['programado', 'ambulatorio', 'urgente', 'bloco_central'])
                ->default('programado')
                ->change();
        });

        DB::table('slots')->where('tipo', 'bloco_central')->update(['tipo' => 'programado']);

        Schema::table('slots', function (Blueprint $table) {
            $table->enum('tipo', ['programado', 'ambulatorio', 'urgente'])
                ->default('programado')
                ->change();
        });
    }
};
