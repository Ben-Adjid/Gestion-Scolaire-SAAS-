<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retrait des abonnements, des formules et de la facturation : la plateforme devient une application simple.
 * Les tables de facturation (renouvellements, demandes, relances, coordonnées de paiement) sont supprimées,
 * ainsi que les colonnes d'abonnement de la table des établissements.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('demandes_abonnement');
        Schema::dropIfExists('relances_abonnement');
        Schema::dropIfExists('abonnement_paiements');
        Schema::dropIfExists('parametres_plateforme');

        Schema::table('etablissements', function (Blueprint $table) {
            foreach (['plan', 'statut_abonnement', 'abonnement_debut', 'abonnement_fin'] as $colonne) {
                if (Schema::hasColumn('etablissements', $colonne)) {
                    $table->dropColumn($colonne);
                }
            }
        });
    }

    /** Retour arrière partiel : les colonnes reviennent, les données de facturation supprimées ne sont pas restaurées. */
    public function down(): void
    {
        Schema::table('etablissements', function (Blueprint $table) {
            $table->string('plan')->default('standard')->nullable();
            $table->string('statut_abonnement')->default('actif')->nullable();
            $table->date('abonnement_debut')->nullable();
            $table->date('abonnement_fin')->nullable();
        });
    }
};
