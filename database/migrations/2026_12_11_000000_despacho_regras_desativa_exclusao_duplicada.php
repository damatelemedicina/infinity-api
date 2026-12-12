<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DespachoRegrasDesativaExclusaoDuplicada extends Migration
{
    /**
     * Desativa as exclusões ativas repetidas: mesma empresa, médico, tipo de
     * exame, cliente e período. Fica a de menor id. A repetida não muda o
     * despacho, só polui a lista. As desativadas ficam no log.
     */
    public function up()
    {
        $query = DB::table('despacho_regras');
        $query->where('tipo', 'EXCLUSAO');
        $query->where('ativa', 1);
        $query->orderBy('id');
        $regras = $query->get();

        $vistas = [];
        $desativar = [];

        foreach ($regras as $regra) {
            $chave = implode('|', [
                $regra->empresa_id,
                $regra->medico_id,
                $regra->tipo_exame_id,
                (int) $regra->cliente_id,
                $regra->dias,
                $regra->hora_inicial,
                $regra->hora_final,
            ]);

            if (isset($vistas[$chave])) {
                $desativar[] = $regra->id;
                continue;
            }

            $vistas[$chave] = $regra->id;
        }

        if (!$desativar) return;

        $update = DB::table('despacho_regras');
        $update->whereIn('id', $desativar);
        $update->update(['ativa' => 0]);

        Log::info('Exclusões duplicadas desativadas: ' . implode(',', $desativar));
    }

    /**
     * Não há como saber quais regras eram duplicadas depois de desativadas.
     * Os ids ficam no log do up().
     */
    public function down()
    {
    }
}
