<?php

namespace App\Http\Controllers;

use App\Enum\MeioContacto;
use App\Enum\ResultadoChamada;
use App\Http\Controllers\Controller;
use App\Models\WaitingList;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class WaitingListCallController extends Controller
{
    public function pedirChamada(Request $request, int $id)
    {
        // validate
        $validate = $request->validate([
            'data_pretendida' => 'required|date|after:today',
            'tipo_chamada' => 'required|string',
            'observacoes' => 'nullable'
        ]);

        // Bloquear a linha do doente evita duas convocatórias em simultâneo
        $bloqueio = DB::transaction(function () use ($id, $validate) {
            $doente = WaitingList::lockForUpdate()->findOrFail($id);

            if ($motivo = $doente->bloqueio_convocatoria) {
                return $motivo;
            }

            DB::table('waiting_list_calls')->insert([
                'waiting_list_id'      => $id,
                'pedido_por_user_id'   => auth()->id(),
                'pedido_em'            => now(),
                'tipo_chamada'         => $validate['tipo_chamada'], // Ambulatório/Base/SIGIC
                'data_pretendida'      => $validate['data_pretendida'],
                'observacoes_pedido'   => $validate['observacoes'] ?? null,
                'estado_novo'          => 'Suspenso',
                'created_at'           => now(),
                'updated_at'           => now(),
            ]);

            return null;
        });

        if ($bloqueio) {
            return back()->with('toast', [
                'type' => 'error',
                'title' => 'Doente não pode ser convocado',
                'description' => "Estado atual: {$bloqueio}.",
            ]);
        }

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Convocatória criada com sucesso',
            'description' =>  'Doente colocado em suspensão e pedido enviado à secretaria.',
        ]);
    }

    public function respostaChamada(Request $request, int $callId)
    {
        $request->validate([
            'resultado' => ['required', Rule::enum(ResultadoChamada::class)],
            'meio_contacto' => ['required', Rule::enum(MeioContacto::class)],
            'data_agendada' => ['required_if:resultado,Agendado', 'nullable', 'date'],
            'observacoes' => ['nullable', 'string'],
        ]);

        $call = DB::table('waiting_list_calls')->where('id', $callId)->first();
        if (!$call) {
            return back()->with('error', 'Pedido de chamada não encontrado.');
        }

        // 2. Atualizar o pedido de chamada
        DB::table('waiting_list_calls')->where('id', $callId)->update([
            'secretaria_user_id' => auth()->id(),
            'secretaria_em' => now(),
            'meio_contacto' => $request->meio_contacto,
            'estado_anterior' => $call->estado_novo,
            'estado_novo' => $request->resultado,
            'resultado' => $request->resultado,
            'data_agendada' => $request->data_agendada,
            'observacoes_secretaria' => $request->observacoes,
            'updated_at' => now(),
        ]);

        $doente = WaitingList::findOrFail($call->waiting_list_id);

        $doente->situacao_interna =  $request->resultado;

        $doente->save();

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Sucesso',
            'description' => 'Os dados foram registado com sucesso.',
        ]);
    }


    public function chamadasPendentes()
    {
        $chamadas = DB::table('waiting_list_calls')
            ->whereNull('resultado')
            ->orderBy('pedido_em', 'asc')
            ->get()
            ->map(function ($call) {
                $call->doente = DB::table('waiting_list')->where('id', $call->waiting_list_id)->first();
                $call->pedido_por_user = DB::table('users')
                    ->where('id', $call->pedido_por_user_id)
                    ->first(['id', 'name']);
                return $call;
            });

        return Inertia::render('WaitingList/ChamadasPendentes', [
            'chamadas' => $chamadas,
            'resultados' => ResultadoChamada::getAll(),
            'meiosContacto' => MeioContacto::getAll(),
        ]);
    }
}
