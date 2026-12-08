<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plateforme à établissement unique : les groupes scolaires (multi-sites) sont retirés,
 * et le super administrateur est rattaché à l'établissement pour disposer des mêmes accès.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('etablissements', function (Blueprint $table) {
            if (Schema::hasColumn('etablissements', 'groupe_scolaire_id')) {
                $table->dropConstrainedForeignId('groupe_scolaire_id');
            }
        });

        Schema::dropIfExists('groupes_scolaires');

        $etablissementId = DB::table('etablissements')->orderBy('id')->value('id');
        if ($etablissementId) {
            DB::table('users')
                ->where('role', 'super_admin')
                ->whereNull('etablissement_id')
                ->update(['etablissement_id' => $etablissementId]);
        }
    }

    /** Retour arrière partiel : la structure des groupes revient vide, sans leurs données. */
    public function down(): void
    {
        Schema::create('groupes_scolaires', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->timestamps();
        });

        Schema::table('etablissements', function (Blueprint $table) {
            $table->foreignId('groupe_scolaire_id')->nullable()->constrained('groupes_scolaires')->nullOnDelete();
        });
    }
};
