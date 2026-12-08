<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Frais d'inscription fixés par l'école pour chaque niveau : {"6ème": 15000, "Seconde": 25000}.
        Schema::table('etablissements', function (Blueprint $table) {
            $table->json('frais_inscription_niveaux')->nullable()->after('recu_mentions');
        });
    }

    public function down(): void
    {
        Schema::table('etablissements', fn (Blueprint $t) => $t->dropColumn('frais_inscription_niveaux'));
    }
};
