<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class MedicosAddPodeRecusar extends Migration
{
    /**
     * Controla se o botão "Recusar exame" aparece para o médico.
     */
    public function up()
    {
        Schema::table('medicos', function (Blueprint $table) {
            $table->boolean('pode_recusar')->default(true);
        });
    }

    public function down()
    {
        Schema::table('medicos', function (Blueprint $table) {
            $table->dropColumn('pode_recusar');
        });
    }
}
