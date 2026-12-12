<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class DespachoRegra extends BaseModel
{
    use HasFactory;

    static function serverProcessing($empresa_id, $medico_id = null)
    {
        $whereColumns = [
            'despacho_regras.id',
            'despacho_regras.nome',
            'clientes.nome',
            'medicos.nome',
            'tipo_exames.nome',
            DB::raw('case despacho_regras.ativa when 1 then "SIM" else "NAO" end'),
            'despacho_regras.tipo',
        ];

        $query = DB::table('despacho_regras')
            ->select('despacho_regras.id', 'despacho_regras.nome as regra', 'despacho_regras.ativa', 'despacho_regras.tipo', 'medicos.nome as medico')
            ->selectRaw('coalesce(clientes.nome, "TODOS") as cliente')
            ->selectRaw('coalesce(tipo_exames.nome, "TODOS") as tipo_exame')
            ->selectRaw('case despacho_regras.ativa when 1 then "SIM" else "NAO" end as status')
            ->leftJoin('medicos', 'medicos.id', '=', 'despacho_regras.medico_id')
            ->leftJoin('tipo_exames', 'tipo_exames.id', '=', 'despacho_regras.tipo_exame_id')
            ->leftJoin('clientes', 'clientes.id', '=', 'despacho_regras.cliente_id')
            ->where('despacho_regras.empresa_id', $empresa_id);

        // sem médico informado a lista fica vazia
        if (empty($medico_id)) {
            $query->whereRaw('1 = 0');
        } else {
            $query->where('despacho_regras.medico_id', $medico_id);
        }

        return self::serverProcessingBase($query, $whereColumns);
    }
}
