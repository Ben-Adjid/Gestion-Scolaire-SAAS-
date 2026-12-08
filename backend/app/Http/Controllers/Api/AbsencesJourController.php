<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Absence;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Liste des absents et retards d'une journée, à exporter en CSV (surveillance, portail, bureau). */
class AbsencesJourController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
        $this->middleware('role:admin,proviseur,censeur,cpe,surveillant,secretaire');
    }

    public function exporter(Request $request): StreamedResponse
    {
        $data = $request->validate(['date' => ['nullable', 'date']]);
        $date = Carbon::parse($data['date'] ?? now()->toDateString())->toDateString();
        $etablissement = (int) $request->user()->etablissement_id;

        $absences = Absence::with('etudiant.classe:id,nom')
            ->whereDate('date', $date)
            ->whereHas('etudiant', fn ($q) => $q->where('etablissement_id', $etablissement))
            ->get()
            ->sortBy(fn (Absence $a) => ($a->etudiant?->classe?->nom ?? '').' '.$a->etudiant?->nom);

        return response()->streamDownload(function () use ($absences) {
            $sortie = fopen('php://output', 'w');
            // BOM UTF-8 pour que Excel lise correctement les accents.
            fwrite($sortie, "\xEF\xBB\xBF");
            fputcsv($sortie, ['Date', 'Classe', 'Matricule', 'Nom', 'Prénom', 'Type', 'Justifiée'], ';');
            foreach ($absences as $a) {
                fputcsv($sortie, [
                    Carbon::parse($a->date)->format('d/m/Y'),
                    $a->etudiant?->classe?->nom ?? '',
                    $a->etudiant?->matricule ?? '',
                    $a->etudiant?->nom ?? '',
                    $a->etudiant?->prenom ?? '',
                    $a->type === 'retard' ? 'Retard' : 'Absence',
                    $a->justifie ? 'Oui' : 'Non',
                ], ';');
            }
            fclose($sortie);
        }, 'absences-'.$date.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
