<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Date de début de l'abonnement en cours, saisie lors de l'activation manuelle.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('etablissements', function (Blueprint $table) {
            if (! Schema::hasColumn('etablissements', 'abonnement_debut')) {
                $table->date('abonnement_debut')->nullable()->after('abonnement_fin');
            }
        });
    }

    public function down(): void
    {
        Schema::table('etablissements', function (Blueprint $table) {
            if (Schema::hasColumn('etablissements', 'abonnement_debut')) {
                $table->dropColumn('abonnement_debut');
            }
        });
    }
};
