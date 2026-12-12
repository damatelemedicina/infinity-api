<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MedicosReservaMaximaDasRegras extends Migration
{
    /**
     * Preenche a reserva máxima do médico com a soma da quantidade das regras
     * RESERVA ativas dele (todas as empresas). Médico sem regra fica nulo, sem
     * limite máximo. Só preenche quem ainda não tem valor, e as regras ficam
     * como estão enquanto o despachante usa elas.
     */
    public function up()
    {
        $query = DB::table('despacho_regras');
        $query->select('medico_id', DB::raw('SUM(quantidade) as total'));
        $query->where('tipo', 'RESERVA');
        $query->where('ativa', 1);
        $query->groupBy('medico_id');
        $totais = $query->get();

        $preenchidos = [];

        foreach ($totais as $item) {
            if ((int) $item->total <= 0) continue;

            $update = DB::table('medicos');
            $update->where('id', $item->medico_id);
            $update->whereNull('reserva_maxima');
            $afetados = $update->update(['reserva_maxima' => (int) $item->total]);

            if ($afetados) $preenchidos[] = $item->medico_id . '=' . $item->total;
        }

        if ($preenchidos) {
            Log::info('Reserva máxima preenchida pelas regras (médico=total): ' . implode(', ', $preenchidos));
        }
    }

    /**
     * Os valores podem ter sido editados depois, então não há como desfazer
     * só o que a migration preencheu. Os ids ficam no log do up().
     */
    public function down()
    {
    }
}
