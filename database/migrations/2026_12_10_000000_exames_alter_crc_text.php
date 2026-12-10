<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class ExamesAlterCrcText extends Migration
{
    /**
     * O crc recebe um sufixo a cada laudo com impossibilidade ('I') e a cada
     * cópia de exame cancelado ('X'), e estourava o varchar(20).
     * Índice em coluna TEXT exige prefixo, por isso o byCRC é recriado.
     */
    public function up()
    {
        $this->alterar('TEXT', '`crc`(32)');
    }

    public function down()
    {
        $this->alterar('VARCHAR(20)', '`crc`');
    }

    private function alterar($tipo, $colunaIndice)
    {
        $alteracoes = [];

        if (DB::select("SHOW INDEX FROM `exames` WHERE Key_name = 'byCRC'")) {
            $alteracoes[] = 'DROP INDEX `byCRC`';
        }

        $alteracoes[] = "MODIFY `crc` {$tipo} NULL";
        $alteracoes[] = "ADD INDEX `byCRC` ({$colunaIndice}, `ativo`)";

        DB::statement('ALTER TABLE `exames` ' . implode(', ', $alteracoes));
    }
}
