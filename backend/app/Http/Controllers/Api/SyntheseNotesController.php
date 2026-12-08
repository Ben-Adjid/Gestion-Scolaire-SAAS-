<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Note;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Synthèse des notes validées par classe et par matière : moyenne et taux de réussite (≥ 10). */
class SyntheseNotesController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
        $this->middleware('role:admin,proviseur,censeur');
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['trimestre' => ['nullable', 'integer', 'between:1,3']]);
        $etablissement = (int) $request->user()->etablissement_id;

        $requete = Note::withoutGlobalScopes()
            ->join('etudiants', 'etudiants.id', '=', 'notes.etudiant_id')
            ->join('classes', 'classes.id', '=', 'etudiants.classe_id')
            ->join('matieres', 'matieres.id', '=', 'notes.matiere_id')
            ->where('etudiants.etablissement_id', $etablissement)
            ->where('notes.statut', 'valide');

        if (! empty($data['trimestre'])) {
            $requete->where('notes.trimestre', $data['trimestre']);
        }

        $lignes = $requete
            ->groupBy('classes.id', 'classes.nom', 'matieres.id', 'matieres.nom')
            ->orderBy('classes.nom')
            ->orderBy('matieres.nom')
            ->get([
                'classes.id as classe_id',
                'classes.nom as classe',
                'matieres.id as matiere_id',
                'matieres.nom as matiere',
            ])
            ->map(function ($ligne) use ($request, $etablissement, $data) {
                $notes = Note::withoutGlobalScopes()
                    ->join('etudiants', 'etudiants.id', '=', 'notes.etudiant_id')
                    ->where('etudiants.classe_id', $ligne->classe_id)
                    ->where('notes.matiere_id', $ligne->matiere_id)
                    ->where('etudiants.etablissement_id', $etablissement)
                    ->where('notes.statut', 'valide')
                    ->when(! empty($data['trimestre']), fn ($q) => $q->where('notes.trimestre', $data['trimestre']))
                    ->pluck('notes.valeur')
                    ->map(fn ($v) => (float) $v);

                $nombre = $notes->count();
                $reussites = $notes->filter(fn ($v) => $v >= 10)->count();

                return [
                    'classe_id' => (int) $ligne->classe_id,
                    'classe' => $ligne->classe,
                    'matiere_id' => (int) $ligne->matiere_id,
                    'matiere' => $ligne->matiere,
                    'nombre_notes' => $nombre,
                    'moyenne' => $nombre ? round($notes->avg(), 2) : null,
                    'taux_reussite' => $nombre ? round($reussites / $nombre * 100) : null,
                ];
            })
            ->values();

        return response()->json($lignes);
    }
}
