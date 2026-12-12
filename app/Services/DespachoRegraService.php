<?php

namespace App\Services;

use App\Models\DespachoRecusa;
use App\Models\DespachoRegra;
use App\Models\Exame;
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
        $query->whereIn('tipo_exame_id', [$exame->exame_id, 0]);
        $query->whereIn('tipo', [self::$EXCLUSIVIDADE, self::$EXCLUSAO]);
        $regras = $query->get();

        $disponivel = function ($donoId) use ($exame) {
            return $this->isDisponivelParaExclusividade($donoId, $exame);
        };

        return in_array((int) $medicoId, $this->getDonos($regras, $exame, time(), $disponivel), true);
    }

    /**
     * Médicos com exclusividade sobre o exame. O escopo da regra pode ser o
     * cliente, o tipo de exame ou os dois (vazio vale para todos). Entre regras
     * que se aplicam, vence a mais específica: cliente e exame, depois só um
     * dos dois, depois nenhum. Exame incompleto considera só as regras que o
     * aceitam. Emergência nunca tem dono.
     */
    public function getDonos($regras, $exame, $agora, callable $disponivel)
    {
        if ((int) $exame->emergencia === self::$EMERGENCIA) return [];

        $incompleto = $this->isIncompleto($exame);
        $candidatas = [];
        $maiorEspecificidade = 0;

        foreach ($regras as $regra) {
            if ($regra->tipo !== self::$EXCLUSIVIDADE) continue;
            if (!$this->seAplica($regra, $exame, $agora)) continue;
            if ($incompleto && !$regra->incompleto) continue;
            if ($this->estaExcluido($regras, $regra->medico_id, $exame, $agora)) continue;
            if (!$disponivel($regra->medico_id)) continue;

            $candidatas[] = $regra;
            $maiorEspecificidade = max($maiorEspecificidade, $this->getEspecificidade($regra));
        }

        $donos = [];
        foreach ($candidatas as $regra) {
            if ($this->getEspecificidade($regra) < $maiorEspecificidade) continue;
            $donos[] = (int) $regra->medico_id;
        }

        return array_values(array_unique($donos));
    }

    /**
     * 2 = cliente e tipo de exame, 1 = só um dos dois, 0 = nenhum.
     */
    public function getEspecificidade($regra)
    {
        return ((int) $regra->cliente_id > 0 ? 1 : 0) + ((int) $regra->tipo_exame_id > 0 ? 1 : 0);
    }

    /**
     * O escopo de $a contém o de $b: tudo que $b alcança $a também alcança.
     */
    public function escopoContem($a, $b)
    {
        return ((int) $a->cliente_id === 0 || (int) $a->cliente_id === (int) $b->cliente_id)
            && ((int) $a->tipo_exame_id === 0 || (int) $a->tipo_exame_id === (int) $b->tipo_exame_id);
    }

    /**
     * Existe ao menos um exame que os dois escopos alcançam.
     */
    public function escoposSeCruzam($a, $b)
    {
        $cliente = (int) $a->cliente_id === 0 || (int) $b->cliente_id === 0
            || (int) $a->cliente_id === (int) $b->cliente_id;
        $tipo = (int) $a->tipo_exame_id === 0 || (int) $b->tipo_exame_id === 0
            || (int) $a->tipo_exame_id === (int) $b->tipo_exame_id;
        return $cliente && $tipo;
    }

    /**
     * Escopos iguais, ou que se cruzam sem um conter o outro (cliente X em
     * qualquer exame contra ECG em qualquer cliente). Um escopo dentro do outro
     * é válido: a regra mais específica vence.
     */
    public function escoposSeAtrapalham($a, $b)
    {
        if (!$this->escoposSeCruzam($a, $b)) return false;
        $iguais = $this->escopoContem($a, $b) && $this->escopoContem($b, $a);
        return $iguais || (!$this->escopoContem($a, $b) && !$this->escopoContem($b, $a));
    }

    /**
     * Duas regras cruzam quando têm ao menos um dia em comum e os horários se
     * sobrepõem.
     */
    public function cruzaPeriodo($regra, $outra)
    {
        $dias = array_intersect($this->getDias($regra->dias), $this->getDias($outra->dias));
        if (!$dias) return false;
        return strtotime($regra->hora_inicial) <= strtotime($outra->hora_final)
            && strtotime($outra->hora_inicial) <= strtotime($regra->hora_final);
    }

    /**
     * Outra exclusividade ativa, de outro médico, que deixaria dois donos para
     * o mesmo exame no mesmo período: escopos iguais, ou que se cruzam sem um
     * conter o outro.
     */
    public function getConflito($regra)
    {
        $query = DespachoRegra::query();
        $query->where('ativa', 1);
        $query->where('tipo', self::$EXCLUSIVIDADE);
        $query->where('empresa_id', $regra->empresa_id);
        $query->where('medico_id', '<>', $regra->medico_id);
        if ($regra->id) $query->where('id', '<>', $regra->id);

        return $query->get()->first(function ($outra) use ($regra) {
            return $this->escoposSeAtrapalham($regra, $outra)
                && $this->cruzaPeriodo($regra, $outra);
        });
    }

    /**
     * Lista de dias sem itens vazios (valores antigos vêm com vírgula na frente).
     */
    public function getDias($dias)
    {
        if (is_array($dias)) $dias = implode(',', $dias);
        return array_values(array_filter(array_map('trim', explode(',', (string) $dias))));
    }

    /**
     * Duas regras do mesmo médico se atrapalham quando o escopo da exclusão
     * contém o da exclusividade (anula tudo que ela alcança), ou quando são
     * exclusões de escopo igual (repetida). Exclusão que cobre só uma parte da
     * exclusividade é válida: tira aquela parte.
     */
    public function colidemNoMedico($regra, $outra)
    {
        if ($regra->tipo === $outra->tipo) {
            return $regra->tipo === self::$EXCLUSAO
                && $this->escopoContem($regra, $outra)
                && $this->escopoContem($outra, $regra);
        }

        return $regra->tipo === self::$EXCLUSIVIDADE
            ? $this->escopoContem($outra, $regra)
            : $this->escopoContem($regra, $outra);
    }

    /**
     * Outra regra ativa do mesmo médico que anula ou repete esta no período.
     */
    public function getConflitoDoMedico($regra)
    {
        $query = DespachoRegra::query();
        $query->where('ativa', 1);
        $query->whereIn('tipo', [self::$EXCLUSIVIDADE, self::$EXCLUSAO]);
        $query->where('empresa_id', $regra->empresa_id);
        $query->where('medico_id', $regra->medico_id);
        if ($regra->id) $query->where('id', '<>', $regra->id);

        return $query->get()->first(function ($outra) use ($regra) {
            return $this->cruzaPeriodo($regra, $outra)
                && $this->colidemNoMedico($regra, $outra);
        });
    }

    /**
     * Reserva máxima é o total de laudos do dia que o médico pode receber.
     * Nulo é sem limite. Ao atingir, a exclusividade dele fica suspensa no dia.
     */
    public function atingiuReservaMaxima($medico)
    {
        return $this->isReservaMaximaAtingida($medico->reserva_maxima, $this->getLaudosDoDia($medico->id));
    }

    public function isReservaMaximaAtingida($maxima, $laudosDoDia)
    {
        if (is_null($maxima)) return false;
        return (int) $laudosDoDia >= (int) $maxima;
    }

    protected function getLaudosDoDia($medicoId)
    {
        $query = Exame::query();
        $query->where('medico_id', $medicoId);
        $query->where('ativo', 1);
        $query->whereDate('despacho_date', date('Y-m-d'));
        return $query->count();
    }

    protected function isDisponivelParaExclusividade($medicoId, $exame)
    {
        $medico = Medico::where('id', $medicoId)->first();
        if (!$medico || (int) $medico->situacao !== Medico::$ATIVO || $medico->fora_despacho) return false;
        if ($this->atingiuReservaMaxima($medico)) return false;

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
        if ((int) $regra->tipo_exame_id > 0 && (int) $regra->tipo_exame_id !== (int) $exame->exame_id) return false;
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
