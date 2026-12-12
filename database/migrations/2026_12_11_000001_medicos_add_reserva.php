<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class MedicosAddReserva extends Migration
{
    /**
     * Reserva é a quantidade de laudos que podem ser atribuídos ao médico.
     * Nulo significa sem reserva mínima / sem limite máximo.
     * Por enquanto o despachante não lê estes campos.
     */
    public function up()
    {
        Schema::table('medicos', function (Blueprint $table) {
            $table->unsignedInteger('reserva_minima')->nullable();
            $table->unsignedInteger('reserva_maxima')->nullable();
        });
    }

    public function down()
    {
        Schema::table('medicos', function (Blueprint $table) {
            $table->dropColumn(['reserva_minima', 'reserva_maxima']);
        });
    }
}
