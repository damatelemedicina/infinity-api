<?php

namespace App\Console\Commands;

use App\Models\DespachoRegra;
use App\Services\DespachoRegraService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Conferência SOMENTE LEITURA das regras de despacho ativas (exclusividade e
 * exclusão). Não grava nada. Usa a mesma lógica de escopo e conflito da API.
 *
 * Uso: php artisan despacho:conflito [--empresa=ID]
 */
class DespachoConflito extends Command
{
    protected $signature = 'despacho:conflito {--empresa= : Só as regras desta empresa}';

    protected $description = 'Lista regras ativas de exclusividade/exclusão em conflito (somente leitura)';

    protected static $DIAS = ['DOM', 'SEG', 'TER', 'QUA', 'QUI', 'SEX', 'SAB'];

    protected $service;

    protected $medico;
    protected $cliente;
    protected $tipoExame;
    protected $empresa;

    public function __construct(DespachoRegraService $service)
    {
        parent::__construct();
        $this->service = $service;
    }

    public function handle(): int
    {
        $this->medico = DB::table('medicos')->pluck('nome', 'id');
        $this->cliente = DB::table('clientes')->pluck('nome', 'id');
        $this->tipoExame = DB::table('tipo_exames')->pluck('nome', 'id');
        $this->empresa = DB::table('empresas')->pluck('login', 'id');

        $query = DespachoRegra::query();
        $query->where('ativa', 1);
        $query->whereIn('tipo', ['EXCLUSIVIDADE', 'EXCLUSAO']);
        if ($this->option('empresa')) $query->where('empresa_id', $this->option('empresa'));
        $query->orderBy('id');
        $regras = $query->get();

        $achados = $this->getAchados($regras);

        ksort($achados);
        foreach ($achados as $titulo => $lista) {
            $this->newLine();
            $this->info('### ' . $titulo . ' (' . count($lista) . ')');
            foreach ($lista as [$a, $b]) {
                $this->line('  [' . ($this->empresa[$a->empresa_id] ?? $a->empresa_id) . '] médico ' . $a->medico_id . ' ' . ($this->medico[$a->medico_id] ?? '?'));
                $this->line('    ' . $this->descrever($a));
                if ($b) $this->line('    ' . $this->descrever($b) . ' (médico ' . $b->medico_id . ' ' . ($this->medico[$b->medico_id] ?? '?') . ')');
            }
        }

        $this->newLine();
        $this->line('regras ativas analisadas: ' . $regras->count() . ' | grupos com achado: ' . count($achados));

        return self::SUCCESS;
    }

    protected function getAchados($regras)
    {
        $achados = [];

        foreach ($regras as $a) {
            if (array_diff(explode(',', $a->dias), self::$DIAS) || $a->hora_inicial > $a->hora_final) {
                $achados['5 dias ou horário fora do padrão'][] = [$a, null];
            }
        }

        foreach ($regras as $a) {
            foreach ($regras as $b) {
                if ($a->id >= $b->id || $a->empresa_id != $b->empresa_id) continue;
                if (!$this->service->cruzaPeriodo($a, $b)) continue;

                $titulo = $this->getTitulo($a, $b);
                if ($titulo) $achados[$titulo][] = [$a, $b];
            }
        }

        return $achados;
    }

    protected function getTitulo($a, $b)
    {
        $mesmoMedico = $a->medico_id == $b->medico_id;

        if ($a->tipo === 'EXCLUSIVIDADE' && $b->tipo === 'EXCLUSIVIDADE') {
            if (!$this->service->escoposSeAtrapalham($a, $b)) return null;
            return $mesmoMedico
                ? '4 exclusividade repetida (mesmo médico)'
                : '1 dois médicos donos do mesmo exame';
        }

        if (!$mesmoMedico) return null;

        if ($a->tipo !== $b->tipo) {
            return $this->service->colidemNoMedico($a, $b) ? '2 exclusividade anulada por exclusão do mesmo médico' : null;
        }

        return $this->service->colidemNoMedico($a, $b) ? '3 exclusão repetida' : null;
    }

    protected function descrever($regra)
    {
        $cliente = (int) $regra->cliente_id ? ($this->cliente[$regra->cliente_id] ?? $regra->cliente_id) : 'TODOS';
        $exame = (int) $regra->tipo_exame_id ? ($this->tipoExame[$regra->tipo_exame_id] ?? $regra->tipo_exame_id) : 'TODOS';

        return "#{$regra->id} {$regra->tipo} exame={$exame} | cliente={$cliente} | {$regra->dias} {$regra->hora_inicial}-{$regra->hora_final}";
    }
}
