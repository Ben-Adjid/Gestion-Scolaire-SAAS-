<?php

namespace App\Services;

use App\Mail\PaymentReceiptMail;
use App\Models\FraisScolaire;
use App\Models\Paiement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Encaissement d'un paiement de frais scolaires : enregistrement, numéro de reçu propre à l'école,
 * journalisation et envoi du reçu aux tuteurs. Utilisé par la caisse et par l'inscription.
 */
class Encaissement
{
    public static function enregistrer(FraisScolaire $frais, array $donnees, User $agent): Paiement
    {
        $etablissement = $agent->etablissement;

        $paiement = DB::transaction(function () use ($frais, $donnees, $agent, $etablissement) {
            $paiement = Paiement::create([
                'frais_scolaire_id' => $frais->id,
                'etudiant_id' => $frais->etudiant_id,
                'montant' => $donnees['montant'],
                'date_paiement' => $donnees['date_paiement'],
                'mode_paiement' => $donnees['mode'],
                'enregistre_par' => $agent->id,
                'payeur_nom' => filled($donnees['payeur_nom'] ?? null) ? trim($donnees['payeur_nom']) : null,
                'reference' => $donnees['reference'] ?? null,
                'statut' => 'completed',
            ]);

            // Numéro de reçu propre à l'école, attribué dans la même transaction que l'encaissement.
            $paiement->update(['numero_recu' => NumeroRecu::attribuer(
                $paiement->etablissement_id,
                $etablissement?->recu_prefixe,
                $frais->annee_scolaire,
            )]);

            return $paiement;
        });

        AuditLogger::log($agent, 'create', 'Paiement', $paiement->id, "Paiement de {$paiement->montant} pour les frais {$frais->id}",
            null, [
                'frais_id' => $frais->id,
                'etudiant_id' => $paiement->etudiant_id,
                'montant' => (float) $paiement->montant,
                'mode' => $paiement->mode_paiement,
                'date' => (string) $paiement->date_paiement,
                'reference' => $paiement->reference,
            ]);

        self::envoyerRecu($paiement);

        return $paiement;
    }

    /** Reçu envoyé aux tuteurs qui ont une adresse e-mail et n'ont pas désactivé l'envoi. Ne bloque jamais l'encaissement. */
    public static function envoyerRecu(Paiement $paiement): void
    {
        $destinataires = $paiement->etudiant?->parents()
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->where('recevoir_recu_email', true)
            ->pluck('email')
            ->unique()
            ->values()
            ->all();

        if ($destinataires === []) {
            return;
        }

        try {
            // Mise en file d'attente : l'envoi (et le PDF) se fait hors de la requête, par le worker.
            Mail::to($destinataires)->queue(new PaymentReceiptMail($paiement));
        } catch (\Throwable $e) {
            Log::error('Reçu non mis en file d’attente : l’encaissement reste valide.', [
                'paiement_id' => $paiement->id,
                'erreur' => $e->getMessage(),
            ]);
        }
    }
}
