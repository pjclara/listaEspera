<?php

use App\Models\Team;
use App\Models\User;
use App\Models\WaitingList;
use Database\Seeders\RolesSeeder;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function () {
    $this->seed(RolesSeeder::class);

    WaitingList::create(['id' => 1, 'num_processo' => 'T1', 'situacao' => 'Inscrito', 'estado' => 'A']);
});

function utilizadorCom(string $role, ?int $teamId = null): User
{
    $user = User::factory()->create(['team_id' => $teamId]);
    $user->assignRole($role);

    return $user;
}

function criarChamada(?int $userId = null): int
{
    return DB::table('waiting_list_calls')->insertGetId([
        'waiting_list_id' => 1,
        'pedido_por_user_id' => $userId,
        'pedido_em' => now(),
        'estado_novo' => 'Suspenso',
    ]);
}

test('visitantes são enviados para o login', function (string $method, string $url) {
    criarChamada();

    $this->{$method}($url)->assertRedirect('/login');
})->with([
    ['get', '/waiting-list/chamadas/pendentes'],
    ['post', '/waiting-list/1/pedir-chamada'],
    ['post', '/waiting-list/chamada/1/resposta'],
    ['post', '/waiting-list/1/situacao-interna'],
]);

test('phpinfo não está disponível', function () {
    $this->get('/phpinfo')->assertNotFound();
});

test('utilizador sem permissões não vê as chamadas', function () {
    $this->actingAs(User::factory()->create())
        ->get('/waiting-list/chamadas/pendentes')
        ->assertForbidden();
});

test('membro de equipa pede chamada mas não responde', function () {
    $this->actingAs(utilizadorCom('team_member'));

    $this->post('/waiting-list/1/pedir-chamada', [
        'data_pretendida' => now()->addWeek()->toDateString(),
        'tipo_chamada' => 'Base',
        'observacoes' => null,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $id = DB::table('waiting_list_calls')->value('id');
    expect($id)->not->toBeNull();

    $this->post("/waiting-list/chamada/{$id}/resposta", ['resultado' => 'Recusou'])->assertForbidden();
    $this->post('/waiting-list/1/situacao-interna', ['situacao_interna' => 'Recusou'])->assertForbidden();
});

test('chamada respondida sai das pendentes e só expõe id e nome de quem pediu', function () {
    $secretaria = utilizadorCom('secretaria');
    $this->actingAs($secretaria);
    $id = criarChamada($secretaria->id);

    $pendentes = fn () => $this->get('/waiting-list/chamadas/pendentes')->assertOk()->viewData('page')['props']['chamadas'];

    $antes = json_decode(json_encode($pendentes()), true);
    expect($antes)->toHaveCount(1)
        ->and(array_keys($antes[0]['pedido_por_user']))->toBe(['id', 'name']);

    $this->post("/waiting-list/chamada/{$id}/resposta", ['resultado' => 'Recusou'])->assertSessionHasNoErrors();

    expect($pendentes())->toHaveCount(0);
    $this->assertDatabaseHas('waiting_list_calls', ['id' => $id, 'resultado' => 'Recusou']);
});

test('migração preenche o resultado das chamadas já respondidas', function () {
    $respondida = criarChamada();
    DB::table('waiting_list_calls')->where('id', $respondida)->update(['estado_novo' => 'Recusou', 'secretaria_em' => now()]);
    $pendente = criarChamada();

    (require database_path('migrations/2026_12_24_230000_backfill_resultado_on_waiting_list_calls_table.php'))->up();

    $this->assertDatabaseHas('waiting_list_calls', ['id' => $respondida, 'resultado' => 'Recusou']);
    $this->assertDatabaseHas('waiting_list_calls', ['id' => $pendente, 'resultado' => null]);
});

test('exportação de membro inclui só a sua equipa', function () {
    Excel::fake();
    $a = Team::create(['nome' => 'A']);
    $b = Team::create(['nome' => 'B']);
    WaitingList::create(['id' => 2, 'num_processo' => 'T2', 'team_id' => $a->id]);
    WaitingList::create(['id' => 3, 'num_processo' => 'T3', 'team_id' => $b->id]);

    $membro = utilizadorCom('team_member', $a->id);
    $membro->givePermissionTo('waiting_list.export');

    $this->actingAs($membro)->get('/waiting/export')->assertOk();

    Excel::assertDownloaded('lista_espera.xlsx', fn ($export) => $export->collection()->count() === 1);
});

test('líder com permissão de gestão só edita a sua equipa', function () {
    $a = Team::create(['nome' => 'A']);
    $b = Team::create(['nome' => 'B']);
    $da = WaitingList::create(['id' => 2, 'team_id' => $a->id]);
    $db = WaitingList::create(['id' => 3, 'team_id' => $b->id]);

    $lider = utilizadorCom('team_leader', $a->id);
    $lider->givePermissionTo('waiting_list.manage');

    expect($lider->can('update', $da))->toBeTrue()
        ->and($lider->can('update', $db))->toBeFalse();
});

test('utilizador sem equipa não exporta doentes por atribuir', function () {
    $membro = utilizadorCom('team_member');
    $membro->givePermissionTo('waiting_list.export');

    $this->actingAs($membro)->get('/waiting/export')->assertForbidden();
});
