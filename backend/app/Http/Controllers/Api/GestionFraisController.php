<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FraisScolaire;
use App\Models\Paiement;
use App\Services\NotificationParentsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Gestion financière : rapprochement des paiements avec les frais dus, et relance des parents.
 */
class GestionFraisController extends Controller
{
    private const TOLERANCE = 0.01;

    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    /** Rapprochement : totaux, encaissements par mode, frais en retard et statuts incohérents. */
    public function rapprochement(Request $request): JsonResponse
    {
        $data = $request->validate(['annee_scolaire' => ['nullable', 'string', 'max:20']]);
        $aujourdhui = Carbon::today();
        $frais = FraisScolaire::with('etudiant:id,nom,prenom,matricule')
            ->when(! empty($data['annee_scolaire']), fn ($q) => $q->where('annee_scolaire', $data['annee_scolaire']))
            ->get();

        $attendu = 0.0;
        $encaisse = 0.0;
        $enRetard = [];
        $incoherences = [];

        foreach ($frais as $f) {
            $total = (float) $f->montant_total;
            $paye = (float) $f->montant_paye;
            $reste = $total - $paye;
            $attendu += $total;
            $encaisse += $paye;

            $ligne = [
                'frais_id' => $f->id,
                'eleve' => $f->etudiant ? trim("{$f->etudiant->prenom} {$f->etudiant->nom}") : '—',
                'matricule' => $f->etudiant?->matricule,
                'libelle' => $f->libelle,
                'montant_total' => $total,
                'montant_paye' => $paye,
                'reste' => max($reste, 0),
                'echeance' => $f->date_echeance?->toDateString(),
                'statut' => $f->statut,
            ];

            if ($reste > self::TOLERANCE && $f->date_echeance && $f->date_echeance->lt($aujourdhui)) {
                $enRetard[] = $ligne;
            }

            // Statut enregistré qui ne correspond pas aux paiements réellement encaissés.
            $incoherent = ($f->statut === 'paid' && $reste > self::TOLERANCE)
                || ($f->statut === 'pending' && $paye > self::TOLERANCE)
                || ($f->statut === 'partial' && $paye <= self::TOLERANCE);
            if ($incoherent) {
                $incoherences[] = $ligne;
            }
        }

        $parMode = Paiement::where('statut', 'completed')
            ->whereIn('frais_scolaire_id', $frais->pluck('id'))
            ->selectRaw('mode_paiement, SUM(montant) AS total, COUNT(*) AS nombre')
            ->groupBy('mode_paiement')
            ->get()
            ->map(fn ($p) => ['mode' => $p->mode_paiement ?: 'non précisé', 'total' => (float) $p->total, 'nombre' => (int) $p->nombre])
            ->values();

        return response()->json([
            'totaux' => [
                'attendu' => $attendu,
                'encaisse' => $encaisse,
                'reste' => max($attendu - $encaisse, 0),
                'nombre_frais' => $frais->count(),
            ],
            'par_mode' => $parMode,
            'en_retard' => [
                'nombre' => count($enRetard),
                'montant' => array_sum(array_column($enRetard, 'reste')),
                'lignes' => array_slice($enRetard, 0, 100),
            ],
            'incoherences' => $incoherences,
        ]);
    }

    /**
     * Relance les parents des frais en retard. Une même relance n'est envoyée qu'une fois par mois et par frais
     * (journal des notifications).
     */
    public function relancer(NotificationParentsService $notifications): JsonResponse
    {
        $aujourdhui = Carbon::today();
        $relances = 0;

        FraisScolaire::with('etudiant')->get()->each(function (FraisScolaire $f) use ($aujourdhui, $notifications, &$relances) {
            $reste = (float) $f->reste;
            if ($reste <= self::TOLERANCE || ! $f->date_echeance || $f->date_echeance->gte($aujourdhui) || ! $f->etudiant) {
                return;
            }
            $notifications->notifierRetardFrais($f->etudiant, $f, $reste);
            $relances++;
        });

        return response()->json([
            'message' => $relances === 0
                ? 'Aucun frais en retard à relancer.'
                : "{$relances} frais en retard traité(s). Les parents déjà relancés ce mois-ci ne reçoivent rien de plus.",
            'relances' => $relances,
        ]);
    }
}
