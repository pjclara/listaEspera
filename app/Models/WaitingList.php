<?php

namespace App\Models;

use App\Enum\ResultadoChamada;
use App\Enum\ScheduleEstadoTypes;
use Illuminate\Database\Eloquent\Model;

class WaitingList extends Model
{
    protected $table = 'waiting_list';

    protected $fillable = [
        'id',
        'data_marcacao',
        'prioridade',
        'regime',
        'situacao',
        'estado',
        'data_operado',
        'data_agenda',
        'num_processo',
        'nome',
        'sexo',
        'des_grupo',
        'cod_medico',
        'nome_clinico',
        'patologia',
        'des_diagnostico',
        'interv_cirurgica',
        'data_cancel',
        'cancel',
        'des_cancel',
        'team_id',
        'updated_from_excel_at',
        'observacoes_gerais',
        'observacoes_secretaria'
    ];

    public $incrementing = false; // porque o ID vem do Excel

    protected $appends = ['situacao_color', 'medico_nome'];

    protected $casts = [
        'data_marcacao' => 'date:Y-m-d',
        'data_agenda'   => 'date:Y-m-d',
        'data_operado' => 'date',
        'data_cancel' => 'date',
        'updated_from_excel_at' => 'datetime',
    ];



    public function history()
    {
        return $this->hasMany(WaitingListHistory::class);
    }

    public function admin()
    {
        return $this->hasOne(WaitingListAdmin::class);
    }

    public function contacts()
    {
        return $this->hasMany(WaitingListContact::class);
    }

    public function team()
    {
        return $this->belongsTo(Team::class, 'team_id');
    }

    public function schedule()
    {
        return $this->hasOne(Schedule::class);
    }

    public function schedules()
    {
        return $this->hasMany(Schedule::class);
    }

    public function call()
    {
        return $this->hasOne(WaitingListCall::class);
    }

    /** Convocatória ainda sem resposta da secretaria. */
    public function chamadaPendente()
    {
        return $this->hasOne(WaitingListCall::class)->whereNull('resultado');
    }

    /**
     * Qualquer médico pode convocar qualquer doente, independentemente da equipa,
     * exceto se já estiver convocado, agendado ou fora da lista ativa.
     * Devolve o motivo do bloqueio, ou null se puder ser convocado.
     */
    public function getBloqueioConvocatoriaAttribute(): ?string
    {
        if ($this->data_operado) {
            return 'Operado';
        }

        if ($this->data_cancel) {
            return 'Cancelado';
        }

        $agendado = $this->situacao_interna === ResultadoChamada::AGENDADO->value
            || ($this->data_agenda && $this->data_agenda->gte(today()))
            || $this->schedules->contains(fn ($s) => $s->estado !== ScheduleEstadoTypes::CANCELADO->value);

        if ($agendado) {
            return 'Agendado';
        }

        if ($this->chamadaPendente) {
            return 'Convocado';
        }

        if ($this->situacao_interna !== ResultadoChamada::Ativo->value) {
            return $this->situacao_interna ?? 'Sem situação interna';
        }

        return null;
    }

    public function getSituacaoColorAttribute(): string
    {
        return ResultadoChamada::tryFrom($this->situacao_interna ?? '')?->color() ?? 'bg-slate-600';
    }

    public function getMedicoNomeAttribute(): ?string
    {
        return $this->nome_clinico;
    }
}
