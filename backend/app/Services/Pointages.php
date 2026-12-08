<?php

namespace App\Services;

use App\Models\EmploiDuTemps;
use App\Models\Pointage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Pointage par cours : une même source pour la page admin, la tâche « À traiter » et les contrôles.
 */
class Pointages
{
    public const FENETRE_MINUTES = 15;

    /**
     * Cours d'un jour donné, avec le pointage de début et de fin de chaque cours.
     * Un pointage est « manquant » quand sa fenêtre est fermée sans pointage.
     */
    public static function coursDuJour(Carbon $date): Collection
    {
        $date = $date->copy()->startOfDay();
        $maintenant = now();
        $aujourdhui = Carbon::today();

        $pointages = Pointage::whereDate('date', $date->toDateString())
            ->get()
            ->groupBy('emploi_du_temps_id')
            ->map(fn ($groupe) => $groupe->keyBy('type'));

        return EmploiDuTemps::where('jour', $date->dayOfWeekIso)
            ->with(['enseignant:id,nom,prenom', 'classe:id,nom', 'matiere:id,nom', 'creneau'])
            ->get()
            ->filter(fn (EmploiDuTemps $c) => $c->heure_debut !== null && $c->heure_fin !== null)
            ->sortBy(fn (EmploiDuTemps $c) => $c->heure_debut)
            ->values()
            ->map(function (EmploiDuTemps $cours) use ($pointages, $date, $maintenant, $aujourdhui) {
                $parType = $pointages->get($cours->id, collect());
                $debut = $parType->get('debut');
                $fin = $parType->get('fin');

                return [
                    'emploi_du_temps_id' => $cours->id,
                    'enseignant' => $cours->enseignant?->only(['id', 'nom', 'prenom']),
                    'classe' => $cours->classe?->nom,
                    'matiere' => $cours->matiere?->nom,
                    'heure_debut' => substr($cours->heure_debut, 0, 5),
                    'heure_fin' => substr($cours->heure_fin, 0, 5),
                    'debut' => $debut ? ['statut' => $debut->statut, 'heure' => $debut->heure, 'manuel' => (bool) $debut->manuel] : null,
                    'fin' => $fin ? ['statut' => $fin->statut, 'heure' => $fin->heure, 'manuel' => (bool) $fin->manuel] : null,
                    'debut_manquant' => $debut === null && self::fenetreFermee($cours->heure_debut, $date, $maintenant, $aujourdhui),
                    'fin_manquant' => $fin === null && self::fenetreFermee($cours->heure_fin, $date, $maintenant, $aujourdhui),
                ];
            });
    }

    /** Vrai quand la fenêtre de pointage de cette heure est passée pour la date donnée. */
    public static function fenetreFermee(string $heure, Carbon $date, Carbon $maintenant, Carbon $aujourdhui): bool
    {
        if ($date->lt($aujourdhui)) {
            return true;
        }
        if ($date->gt($aujourdhui)) {
            return false;
        }

        $prevue = Carbon::today()->setTimeFromTimeString($heure);

        return $maintenant->gt($prevue->copy()->addMinutes(self::FENETRE_MINUTES));
    }
}
