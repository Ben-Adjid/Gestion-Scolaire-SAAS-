<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PointageRequest;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\Etablissement;
use App\Models\Pointage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use App\Services\AuditLogger;
use App\Services\Pointages;

class PointageController extends Controller
{
    private const FENETRE_MINUTES = 15;

    public function __construct()
    {
        $this->middleware('role:enseignant')->only(['aujourdhui', 'store']);
        $this->middleware('role:admin,proviseur,censeur')->only(['index', 'stats', 'parCours', 'manuel']);
    }

    /**
     * Cours du jour de l'enseignant. Chaque cours a deux pointages possibles, chacun dans sa propre fenêtre :
     * - « debut » : heure prévue de début, ±15 min ;
     * - « fin » : heure prévue de fin, ±15 min.
     */
    public function aujourdhui(Request $request): JsonResponse
    {
        $user = $request->user();
        $enseignantId = $user->enseignant_id ?? Enseignant::where('email', $user->email)->first()?->id;

        if (! $enseignantId) {
            return response()->json(['message' => "Votre compte n'est pas lié à un enseignant."], 422);
        }

        $now = now();
        $jour = $now->dayOfWeekIso;

        $cours = EmploiDuTemps::where('enseignant_id', $enseignantId)
            ->where('jour', $jour)
            ->with(['classe:id,nom,niveau', 'matiere:id,nom,couleur', 'creneau'])
            ->get()
            ->filter(fn (EmploiDuTemps $c) => $c->heure_debut !== null && $c->heure_fin !== null)
            ->sortBy('heure_debut')
            ->values();

        $pointages = Pointage::where('enseignant_id', $enseignantId)
            ->whereDate('date', $now->toDateString())
            ->get()
            ->groupBy('emploi_du_temps_id')
            ->map(fn ($groupe) => $groupe->keyBy('type'));

        $result = $cours->map(function (EmploiDuTemps $cours) use ($pointages, $now) {
            $parType = $pointages->get($cours->id, collect());

            return [
                'emploi_du_temps_id' => $cours->id,
                'classe' => $cours->classe?->nom,
                'matiere' => $cours->matiere?->nom,
                'couleur' => $cours->matiere?->couleur,
                'heure_debut' => substr($cours->heure_debut, 0, 5),
                'heure_fin' => substr($cours->heure_fin, 0, 5),
                'debut' => $this->etatPointage($cours->heure_debut, 'debut', $parType->get('debut'), $now),
                'fin' => $this->etatPointage($cours->heure_fin, 'fin', $parType->get('fin'), $now, $parType->has('debut')),
            ];
        });

        return response()->json([
            'code' => Enseignant::find($enseignantId)?->code_pointe,
            'maintenant' => $now->format('H:i'),
            'cours' => $result->values(),
        ]);
    }

    /** Fenêtre et état d'un pointage (début ou fin) pour un cours. */
    private function etatPointage(string $heure, string $type, ?Pointage $pointage, Carbon $now, bool $debutPointe = true): array
    {
        [$min, $max] = $this->fenetre($heure);

        // La fin ne se pointe qu'après le début du même cours.
        $etat = match (true) {
            $pointage !== null => 'pointe',
            $type === 'fin' && ! $debutPointe => 'bloque',
            $now->lt($min) => 'a_venir',
            $now->gt($max) => 'manque',
            default => 'ouvert',
        };

        return [
            'type' => $type,
            'heure_prevue' => substr($heure, 0, 5),
            'etat' => $etat,
            'pointable' => $etat === 'ouvert',
            'ouverture' => $min->format('H:i'),
            'fermeture' => $max->format('H:i'),
            'pointage' => $pointage ? ['statut' => $pointage->statut, 'heure' => $pointage->heure] : null,
        ];
    }

    /** @return array{0: Carbon, 1: Carbon} Bornes de la fenêtre autour de l'heure prévue du jour. */
    private function fenetre(string $heure): array
    {
        $prevue = Carbon::today()->setTimeFromTimeString($heure);

        return [
            $prevue->copy()->subMinutes(self::FENETRE_MINUTES),
            $prevue->copy()->addMinutes(self::FENETRE_MINUTES),
        ];
    }

    public function store(PointageRequest $request): JsonResponse
    {
        $enseignantId = $request->user()->enseignant_id;

        if (! $enseignantId) {
            return response()->json(['message' => "Votre compte n'est pas lié à un enseignant."], 422);
        }

        // Le code de pointage personnel est vérifié à chaque pointage (insensible à la casse et aux espaces).
        $codeAttendu = Enseignant::find($enseignantId)?->code_pointe;
        $codeSaisi = strtoupper(trim((string) $request->input('code')));
        if (! $codeAttendu || ! hash_equals(strtoupper($codeAttendu), $codeSaisi)) {
            return response()->json(['message' => 'Code de pointage incorrect.'], 422);
        }

        $now = now();
        $jour = $now->dayOfWeekIso;
        $type = $request->input('type', 'debut');

        $cours = EmploiDuTemps::where('enseignant_id', $enseignantId)
            ->where('id', $request->input('emploi_du_temps_id'))
            ->where('jour', $jour)
            ->first();

        if (! $cours || ! $cours->heure_debut || ! $cours->heure_fin) {
            return response()->json(['message' => "Ce cours ne vous concerne pas aujourd'hui."], 422);
        }

        if ($type === 'fin' && ! Pointage::where('enseignant_id', $enseignantId)
            ->where('emploi_du_temps_id', $cours->id)
            ->where('type', 'debut')
            ->whereDate('date', $now->toDateString())
            ->exists()) {
            return response()->json(['message' => "Pointez d'abord le début de ce cours."], 422);
        }

        $heurePrevue = $type === 'fin' ? $cours->heure_fin : $cours->heure_debut;
        [$min, $max] = $this->fenetre($heurePrevue);

        if ($now->lt($min)) {
            return response()->json([
                'message' => "Trop tôt. Vous pourrez pointer à partir de {$min->format('H:i')}.",
            ], 422);
        }

        if ($now->gt($max)) {
            return response()->json([
                'message' => "Fenêtre de pointage dépassée ({$max->format('H:i')}).",
            ], 422);
        }

        if (Pointage::where('enseignant_id', $enseignantId)
            ->where('emploi_du_temps_id', $cours->id)
            ->where('type', $type)
            ->whereDate('date', $now->toDateString())
            ->exists()) {
            return response()->json([
                'message' => $type === 'fin' ? 'Vous avez déjà pointé la fin de ce cours.' : 'Vous avez déjà pointé le début de ce cours.',
            ], 422);
        }

        $distance = null;

        if (! config('pointage.mode_test')) {
            // La position de référence est celle de l'établissement de l'enseignant, jamais celle d'un autre établissement.
            $etab = $request->user()->etablissement;

            if (! $etab || ! $etab->latitude || ! $etab->longitude) {
                return response()->json(['message' => "Géolocalisation de l'établissement non configurée."], 422);
            }

            if (! $request->filled('latitude') || ! $request->filled('longitude')) {
                return response()->json(['message' => 'Position GPS requise pour le pointage.'], 422);
            }

            $distance = $this->haversine(
                $etab->latitude,
                $etab->longitude,
                (float) $request->input('latitude'),
                (float) $request->input('longitude')
            );

            if ($distance > ($etab->rayon_pointage ?? 150)) {
                return response()->json(['message' => "Vous devez être dans l'établissement pour pointer."], 422);
            }
        }

        $statut = $now->gt(Carbon::today()->setTimeFromTimeString($heurePrevue)) ? 'retard' : 'a_l_heure';

        $pointage = Pointage::create([
            'enseignant_id' => $enseignantId,
            'emploi_du_temps_id' => $cours->id,
            'type' => $type,
            'date' => $now->toDateString(),
            'heure' => $now->toTimeString(),
            'statut' => $statut,
            'latitude' => $request->input('latitude'),
            'longitude' => $request->input('longitude'),
            'distance_metres' => $distance !== null ? round($distance) : null,
        ]);

        if ($type === 'fin') {
            $message = $statut === 'retard' ? 'Fin de cours enregistrée (en retard).' : "Fin de cours enregistrée (à l'heure).";
        } else {
            $message = $statut === 'retard' ? 'Pointage enregistré (en retard).' : "Pointage enregistré (à l'heure).";
        }

        return response()->json([
            'message' => $message,
            'pointage' => $pointage,
        ]);
    }

    /** Vue par cours : début et fin de chaque cours du jour, avec les pointages manquants. */
    public function parCours(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => ['nullable', 'date']]);
        $date = Carbon::parse($data['date'] ?? now()->toDateString())->startOfDay();

        return response()->json([
            'date' => $date->toDateString(),
            'cours' => Pointages::coursDuJour($date)->values(),
        ]);
    }

    /**
     * Correction par l'administration : un pointage oublié par l'enseignant (début ou fin), avec motif.
     * Enregistré dans le journal d'audit.
     */
    public function manuel(Request $request): JsonResponse
    {
        $data = $request->validate([
            'emploi_du_temps_id' => ['required', 'exists:emploi_du_temps,id'],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'type' => ['required', 'in:debut,fin'],
            'statut' => ['required', 'in:a_l_heure,retard'],
            'motif' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $cours = EmploiDuTemps::findOrFail($data['emploi_du_temps_id']);
        $date = Carbon::parse($data['date'])->startOfDay();

        if ($cours->jour !== $date->dayOfWeekIso) {
            return response()->json(['message' => "Ce cours n'a pas lieu ce jour-là."], 422);
        }

        if (Pointage::where('enseignant_id', $cours->enseignant_id)
            ->where('emploi_du_temps_id', $cours->id)
            ->where('type', $data['type'])
            ->whereDate('date', $date->toDateString())
            ->exists()) {
            return response()->json(['message' => 'Ce pointage existe déjà.'], 422);
        }

        $heure = $data['type'] === 'fin' ? $cours->heure_fin : $cours->heure_debut;

        $pointage = Pointage::create([
            'enseignant_id' => $cours->enseignant_id,
            'emploi_du_temps_id' => $cours->id,
            'type' => $data['type'],
            'date' => $date->toDateString(),
            'heure' => $heure.':00',
            'statut' => $data['statut'],
            'manuel' => true,
            'motif' => $data['motif'],
            'saisi_par' => $request->user()->id,
        ]);

        AuditLogger::log(
            $request->user(),
            'pointage_manuel',
            'Pointage',
            $pointage->id,
            "Pointage manuel ({$data['type']}) du {$date->toDateString()} : {$data['motif']}",
            null,
            $pointage->toArray()
        );

        return response()->json([
            'message' => 'Pointage corrigé et enregistré dans le journal.',
            'pointage' => $pointage,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $date = $request->query('date', now()->toDateString());

        $pointages = Pointage::whereDate('date', $date)
            ->with('emploiDuTemps.creneau')
            ->get()
            ->groupBy('enseignant_id');

        $liste = Enseignant::orderBy('nom')->get()->map(function (Enseignant $enseignant) use ($pointages) {
            $cours = $pointages->get($enseignant->id);

            $dernier = $cours ? $cours->sortByDesc('heure')->first() : null;

            return [
                'enseignant' => $enseignant->only(['id', 'nom', 'prenom', 'specialite', 'email', 'code_pointe']),
                'nb_pointages' => $cours ? $cours->count() : 0,
                'statut' => $dernier ? $dernier->statut : 'absent',
                'heure' => $dernier?->heure,
            ];
        });

        return response()->json($liste);
    }

    public function stats(Request $request): JsonResponse
    {
        $date = $request->query('date', now()->toDateString());

        $total = Enseignant::count();
        $pointes = Pointage::whereDate('date', $date)->distinct('enseignant_id')->count('enseignant_id');
        $retards = Pointage::whereDate('date', $date)->where('statut', 'retard')->distinct('enseignant_id')->count('enseignant_id');

        return response()->json([
            'total' => $total,
            'pointes' => $pointes,
            'retards' => $retards,
            'absents' => $total - $pointes,
        ]);
    }

    private function haversine(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000;

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }
}
