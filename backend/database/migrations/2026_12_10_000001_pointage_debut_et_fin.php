<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Un cours donne lieu à deux pointages : le début (heure prévue de début) et la fin (heure prévue de fin).
return new class extends Migration
{
    public function up()
    {
        Schema::table('pointages', function (Blueprint $table) {
            $table->string('type', 10)->default('debut')->after('emploi_du_temps_id');
            $table->dropUnique(['enseignant_id', 'emploi_du_temps_id', 'date']);
            $table->unique(['enseignant_id', 'emploi_du_temps_id', 'date', 'type'], 'pointages_cours_jour_type_unique');
        });
    }

    public function down()
    {
        Schema::table('pointages', function (Blueprint $table) {
            $table->dropUnique('pointages_cours_jour_type_unique');
            $table->unique(['enseignant_id', 'emploi_du_temps_id', 'date']);
            $table->dropColumn('type');
        });
    }
};
