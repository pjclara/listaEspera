<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Chamadas já respondidas pela secretaria ficaram sem `resultado`;
     * o valor da resposta foi guardado apenas em `estado_novo`.
     */
    public function up(): void
    {
        DB::table('waiting_list_calls')
            ->whereNull('resultado')
            ->whereNotNull('secretaria_em')
            ->update(['resultado' => DB::raw('estado_novo')]);
    }

    public function down(): void
    {
        // Sem reversão: não é possível distinguir os valores preenchidos aqui.
    }
};
