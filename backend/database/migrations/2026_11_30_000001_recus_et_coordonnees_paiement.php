<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Identité des reçus propre à chaque école : préfixe de numérotation, logo, signature, RIB, mentions.
        Schema::table('etablissements', function (Blueprint $table) {
            $table->string('recu_prefixe', 12)->nullable()->after('prefixe_matricule');
            $table->boolean('recu_afficher_logo')->default(true)->after('recu_prefixe');
            $table->string('recu_signature_path')->nullable()->after('recu_afficher_logo');
            $table->text('recu_rib')->nullable()->after('recu_signature_path');
            $table->text('recu_mentions')->nullable()->after('recu_rib');
        });

        // Compteur de reçus par école et par année : la numérotation repart de 1 pour chaque école.
        Schema::create('compteurs_recus', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('etablissement_id');
            $table->string('cle', 16);
            $table->unsignedInteger('dernier')->default(0);
            $table->unique(['etablissement_id', 'cle']);
        });

        Schema::table('paiements', function (Blueprint $table) {
            $table->string('numero_recu', 40)->nullable()->after('reference');
            $table->unique(['etablissement_id', 'numero_recu']);
        });

        Schema::table('abonnement_paiements', function (Blueprint $table) {
            $table->string('numero_recu', 40)->nullable()->after('reference');
            $table->string('compte_libelle', 150)->nullable()->after('mode_paiement');
            $table->timestamp('recu_envoye_at')->nullable()->after('numero_recu');
            $table->unique(['etablissement_id', 'numero_recu']);
        });

        // Coordonnées de paiement de la plateforme (Orange Money, Wave, banques), gérées depuis la console.
        Schema::create('parametres_plateforme', function (Blueprint $table) {
            $table->id();
            $table->string('cle', 80)->unique();
            $table->json('valeur')->nullable();
            $table->timestamps();
        });

        Schema::table('demandes_abonnement', function (Blueprint $table) {
            $table->string('compte_libelle', 150)->nullable()->after('mode_paiement');
        });
    }

    public function down(): void
    {
        Schema::table('demandes_abonnement', fn (Blueprint $t) => $t->dropColumn('compte_libelle'));
        Schema::dropIfExists('parametres_plateforme');
        Schema::table('abonnement_paiements', function (Blueprint $t) {
            $t->dropUnique(['etablissement_id', 'numero_recu']);
            $t->dropColumn(['numero_recu', 'recu_envoye_at']);
        });
        Schema::table('paiements', function (Blueprint $t) {
            $t->dropUnique(['etablissement_id', 'numero_recu']);
            $t->dropColumn('numero_recu');
        });
        Schema::dropIfExists('compteurs_recus');
        Schema::table('etablissements', fn (Blueprint $t) => $t->dropColumn(['recu_prefixe', 'recu_afficher_logo', 'recu_signature_path', 'recu_rib', 'recu_mentions']));
    }
};
