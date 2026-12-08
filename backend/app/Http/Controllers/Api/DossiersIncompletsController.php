<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Etudiant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Élèves dont le dossier est incomplet : sans classe, sans date de naissance ou sans parent rattaché. */
class DossiersIncompletsController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
        $this->middleware('role:admin,proviseur,censeur,secretaire');
    }

    public function index(Request $request): JsonResponse
    {
        $etablissement = (int) $request->user()->etablissement_id;

        $avecParent = DB::table('parent_etudiant')->distinct()->pluck('etudiant_id');

        $dossiers = Etudiant::query()
            ->where('etablissement_id', $etablissement)
            ->orderBy('nom')
            ->get(['id', 'matricule', 'nom', 'prenom', 'classe_id', 'date_naissance'])
            ->map(function (Etudiant $e) use ($avecParent) {
                $manques = [];
                if (! $e->classe_id) {
                    $manques[] = 'sans classe';
                }
                if (! $e->date_naissance) {
                    $manques[] = 'date de naissance manquante';
                }
                if (! $avecParent->contains($e->id)) {
                    $manques[] = 'aucun parent rattaché';
                }

                return $manques ? [
                    'id' => $e->id,
                    'matricule' => $e->matricule,
                    'nom' => trim("{$e->prenom} {$e->nom}"),
                    'manques' => $manques,
                ] : null;
            })
            ->filter()
            ->values();

        return response()->json([
            'nombre' => $dossiers->count(),
            'dossiers' => $dossiers->take(100),
        ]);
    }
}
