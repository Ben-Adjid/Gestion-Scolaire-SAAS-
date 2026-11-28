<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Message libre de l'école accompagnant son paiement de renouvellement (ex. « dépôt effectué à la banque ce matin »).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('demandes_abonnement', function (Blueprint $table) {
            if (! Schema::hasColumn('demandes_abonnement', 'message_client')) {
                $table->text('message_client')->nullable()->after('reference');
            }
        });
    }

    public function down(): void
    {
        Schema::table('demandes_abonnement', function (Blueprint $table) {
            if (Schema::hasColumn('demandes_abonnement', 'message_client')) {
                $table->dropColumn('message_client');
            }
        });
    }
};
