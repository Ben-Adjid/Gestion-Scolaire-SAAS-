<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Pointage corrigé par l'administration (oubli de l'enseignant) : motif et auteur sont conservés.
return new class extends Migration
{
    public function up()
    {
        Schema::table('pointages', function (Blueprint $table) {
            $table->boolean('manuel')->default(false)->after('distance_metres');
            $table->string('motif', 255)->nullable()->after('manuel');
            $table->foreignId('saisi_par')->nullable()->after('motif')->constrained('users')->nullOnDelete();
        });
    }

    public function down()
    {
        Schema::table('pointages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('saisi_par');
            $table->dropColumn(['manuel', 'motif']);
        });
    }
};
