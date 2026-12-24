<?php

use App\Models\Schedule;
use App\Models\Team;
use App\Models\User;
use App\Models\WaitingList;
use Database\Seeders\RolesSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(RolesSeeder::class);
    $this->equipa = Team::create(['nome' => 'A']);
    $this->medico = User::factory()->create(['team_id' => $this->equipa->id]);
    $this->medico->assignRole('team_member');
    $this->actingAs($this->medico);
});

function doente(array $dados = []): WaitingList
{
    return WaitingList::create(['id' => 1, 'num_processo' => 'T1', 'situacao' => 'Inscrito', 'estado' => 'A', ...$dados]);
}

function convocar()
{
    return test()->post('/waiting-list/1/pedir-chamada', [
        'data_pretendida' => now()->addWeek()->toDateString(),
        'tipo_chamada' => 'Base',
    ]);
}

test('qualquer médico convoca um doente sem equipa ou de outra equipa', function (bool $outraEquipa) {
    doente(['team_id' => $outraEquipa ? Team::create(['nome' => 'B'])->id : null]);

    convocar()->assertSessionHas('toast.type', 'success');

    $this->assertDatabaseCount('waiting_list_calls', 1);
})->with([false, true]);

test('doente já convocado não é convocado por outro médico', function () {
    doente();
    convocar();

    $outro = User::factory()->create();
    $outro->assignRole('team_leader');
    $this->actingAs($outro);

    convocar()->assertSessionHas('toast.type', 'error');
    $this->assertDatabaseCount('waiting_list_calls', 1);
});

test('doente agendado no bloco só é bloqueado se o agendamento não estiver cancelado', function (string $estado, int $chamadas) {
    doente();
    $slot = DB::table('slots')->insertGetId([
        'team_id' => $this->equipa->id,
        'sala' => '1',
        'data' => now()->addWeek()->toDateString(),
        'hora_inicio' => '08:00',
        'hora_fim' => '14:00',
    ]);
    Schedule::create(['slot_id' => $slot, 'waiting_list_id' => 1, 'estado' => $estado]);

    convocar();
    $this->assertDatabaseCount('waiting_list_calls', $chamadas);
})->with([['agendado', 0], ['proposto', 0], ['cancelado', 1]]);

test('data de agenda, operado e cancelado do Excel', function (array $dados, int $chamadas) {
    doente($dados);

    convocar();
    $this->assertDatabaseCount('waiting_list_calls', $chamadas);
})->with([
    'agenda futura' => [fn () => ['data_agenda' => now()->addDays(3)->toDateString()], 0],
    'agenda passada' => [fn () => ['data_agenda' => now()->subDays(3)->toDateString()], 1],
    'operado' => [fn () => ['data_operado' => now()->subDay()->toDateString()], 0],
    'cancelado' => [fn () => ['data_cancel' => now()->subDay()->toDateString()], 0],
]);

test('depois da resposta só volta a ser convocado se regressar à lista', function (string $resultado, int $chamadas) {
    doente();
    convocar();

    $secretaria = User::factory()->create();
    $secretaria->assignRole('secretaria');
    $this->actingAs($secretaria);
    $id = DB::table('waiting_list_calls')->value('id');
    $this->post("/waiting-list/chamada/{$id}/resposta", [
        'resultado' => $resultado,
        'data_agendada' => now()->addWeek()->toDateString(),
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->medico);
    convocar();
    $this->assertDatabaseCount('waiting_list_calls', $chamadas);
})->with([['Ativo', 2], ['Agendado', 1], ['Recusou', 1]]);

test('a lista indica o motivo do bloqueio', function () {
    doente();
    convocar();

    $this->get('/waiting-lists')->assertInertia(fn ($page) => $page
        ->where('waitingLists.data.0.bloqueio_convocatoria', 'Convocado'));
});
