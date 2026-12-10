<?php

namespace App\Services;

use App\Models\DespachoRecusa;
use App\Models\DespachoRegra;
use App\Models\Medico;

/**
 * Regras de despacho (exclusividade e exclusão).
 *
 * A mesma resolução de dono existe no despachante Java (ResolvedorDeRegras).
 * Alterou aqui, altere lá.
 */
class DespachoRegraService
{
    protected static $EXCLUSIVIDADE = 'EXCLUSIVIDADE';
    protected static $EXCLUSAO = 'EXCLUSAO';

    protected static $EMERGENCIA = 2;
    protected static $ELETROCARDIOGRAMA = 1;

    protected static $DIAS = ['DOM', 'SEG', 'TER', 'QUA', 'QUI', 'SEX', 'SAB'];

    public function isDono($exame, $medicoId)
    {
        $query = DespachoRegra::query();
        $query->where('ativa', 1);
        $query->where('empresa_id', $exame->empresa_id);
        $query->where('tipo_exame_id', $exame->exame_id);
        $query->whereIn('tipo', [self::$EXCLUSIVIDADE, self::$EXCLUSAO]);
        $regras = $query->get();

        $disponivel = function ($donoId) use ($exame) {
            return $this->isDisponivelParaExclusividade($donoId, $exame);
        };

        return in_array((int) $medicoId, $this->getDonos($regras, $exame, time(), $disponivel), true);
    }

    /**
     * Médicos com exclusividade sobre o exame. A regra de um cliente específico
     * vence a geral. Exame incompleto considera só as regras que o aceitam.
     * Emergência nunca tem dono.
     */
    public function getDonos($regras, $exame, $agora, callable $disponivel)
    {
        if ((int) $exame->emergencia === self::$EMERGENCIA) return [];

        $incompleto = $this->isIncompleto($exame);
        $candidatas = [];
        $temEspecifica = false;

        foreach ($regras as $regra) {
            if ($regra->tipo !== self::$EXCLUSIVIDADE) continue;
            if (!$this->seAplica($regra, $exame, $agora)) continue;
            if ($incompleto && !$regra->incompleto) continue;
            if ($this->estaExcluido($regras, $regra->medico_id, $exame, $agora)) continue;
            if (!$disponivel($regra->medico_id)) continue;

            $candidatas[] = $regra;
            if ((int) $regra->cliente_id > 0) $temEspecifica = true;
        }

        $donos = [];
        foreach ($candidatas as $regra) {
            if ($temEspecifica && (int) $regra->cliente_id === 0) continue;
            $donos[] = (int) $regra->medico_id;
        }

        return array_values(array_unique($donos));
    }

    /**
     * Duas regras cruzam quando têm ao menos um dia em comum e os horários se
     * sobrepõem.
     */
    public function cruzaPeriodo($regra, $outra)
    {
        $dias = array_intersect(explode(',', $regra->dias), explode(',', $outra->dias));
        if (!$dias) return false;
        return strtotime($regra->hora_inicial) <= strtotime($outra->hora_final)
            && strtotime($outra->hora_inicial) <= strtotime($regra->hora_final);
    }

    /**
     * Outra exclusividade ativa, de outro médico, com o mesmo cliente (ou ambas
     * gerais) e o mesmo tipo de exame no mesmo período.
     */
    public function getConflito($regra)
    {
        $query = DespachoRegra::query();
        $query->where('ativa', 1);
        $query->where('tipo', self::$EXCLUSIVIDADE);
        $query->where('empresa_id', $regra->empresa_id);
        $query->where('tipo_exame_id', $regra->tipo_exame_id);
        $query->where('cliente_id', $regra->cliente_id);
        $query->where('medico_id', '<>', $regra->medico_id);
        if ($regra->id) $query->where('id', '<>', $regra->id);

        return $query->get()->first(function ($outra) use ($regra) {
            return $this->cruzaPeriodo($regra, $outra);
        });
    }

    protected function isDisponivelParaExclusividade($medicoId, $exame)
    {
        $medico = Medico::where('id', $medicoId)->first();
        if (!$medico || (int) $medico->situacao !== Medico::$ATIVO || $medico->fora_despacho) return false;

        $query = DespachoRecusa::query();
        $query->where('medico_id', $medicoId);
        $query->where('exame_id', $exame->id);

        return !$query->exists();
    }

    protected function estaExcluido($regras, $medicoId, $exame, $agora)
    {
        foreach ($regras as $regra) {
            if ($regra->tipo !== self::$EXCLUSAO) continue;
            if ((int) $regra->medico_id !== (int) $medicoId) continue;
            if ($this->seAplica($regra, $exame, $agora)) return true;
        }
        return false;
    }

    protected function seAplica($regra, $exame, $agora)
    {
        if ((int) $regra->empresa_id !== (int) $exame->empresa_id) return false;
        if ((int) $regra->tipo_exame_id !== (int) $exame->exame_id) return false;
        if ((int) $regra->cliente_id > 0 && (int) $regra->cliente_id !== (int) $exame->cliente_id) return false;
        return $this->noPeriodo($regra, $agora);
    }

    protected function noPeriodo($regra, $agora)
    {
        if (strpos($regra->dias, self::$DIAS[date('w', $agora)]) === false) return false;
        $horaInicial = strtotime($regra->hora_inicial, $agora);
        $horaFinal = strtotime($regra->hora_final, $agora);
        return $agora >= $horaInicial && $agora <= $horaFinal;
    }

    protected function isIncompleto($exame)
    {
        if ((int) $exame->exame_id !== self::$ELETROCARDIOGRAMA) return false;
        return stripos((string) $exame->arquivo_exame, '.wxml') !== false
            && trim((string) $exame->arquivo_imagem) === '';
    }
}
