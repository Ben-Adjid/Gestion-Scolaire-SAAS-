<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\EtablissementRequest;
use App\Models\Etablissement;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

class EtablissementController extends Controller
{
    public function __construct()
    {
        $this->middleware('role:admin')->only(['update']);
    }

    /** Frais d'inscription fixés par niveau (ex. 6ème, Seconde). Réservé à l'administrateur de l'école. */
    public function fraisInscription(Request $request): JsonResponse
    {
        $data = $request->validate([
            'niveaux' => 'present|array|max:50',
            'niveaux.*' => 'nullable|integer|min:0|max:100000000',
        ]);

        $etablissement = $this->etablissementCourant($request) ?? abort(404);
        // Un niveau sans montant (ou à 0) n'a pas de frais d'inscription.
        $niveaux = collect($data['niveaux'])
            ->filter(fn ($montant) => (int) $montant > 0)
            ->map(fn ($montant) => (int) $montant)
            ->all();

        $etablissement->update(['frais_inscription_niveaux' => $niveaux]);

        AuditLogger::log($request->user(), 'modification', 'etablissements', $etablissement->id,
            'Frais d’inscription par niveau mis à jour ('.count($niveaux).' niveau(x)).');

        return response()->json(['message' => 'Frais d’inscription enregistrés.', 'frais_inscription_niveaux' => $niveaux]);
    }

    /** L'établissement unique de la plateforme, celui du compte connecté (super administrateur compris). */
    private function etablissementCourant(Request $request): ?Etablissement
    {
        $compte = $request->user();

        return ($compte->etablissement_id ? Etablissement::find($compte->etablissement_id) : null)
            ?? Etablissement::query()->orderBy('id')->first();
    }

    public function show(Request $request): JsonResponse
    {
        $etablissement = $this->etablissementCourant($request);

        $donnees = $etablissement ? $etablissement->toArray() : [
            'nom' => 'Gestion scolaire',
            'logo_path' => null,
            'couleur_principale' => null,
            'devise' => null,
            'ministere' => null,
            'annee_scolaire' => null,
            'prefixe_matricule' => null,
        ];

        return response()->json($donnees);
    }

    public function update(EtablissementRequest $request): JsonResponse
    {
        $data = $request->validated();
        unset($data['logo'], $data['recu_signature']);

        if ($request->hasFile('recu_signature')) {
            $directory = public_path('uploads/signatures');
            File::ensureDirectoryExists($directory);

            $file = $request->file('recu_signature');
            $filename = 'signature_'.uniqid().'.'.$file->getClientOriginalExtension();
            $file->move($directory, $filename);

            $data['recu_signature_path'] = 'uploads/signatures/'.$filename;
        }


        if ($request->hasFile('logo')) {
            $directory = public_path('uploads/logos');
            File::ensureDirectoryExists($directory);

            $file = $request->file('logo');
            $filename = 'logo_'.uniqid().'.'.$file->getClientOriginalExtension();
            $file->move($directory, $filename);

            $data['logo_path'] = 'uploads/logos/'.$filename;
        }

        $etablissement = $this->etablissementCourant($request);

        if ($etablissement) {
            $etablissement->update($data);
        } else {
            $etablissement = Etablissement::create($data);
        }

        AuditLogger::log($request->user(), 'modification', 'etablissement', $etablissement->id, "Modification des informations de l'établissement.");

        return response()->json([
            'message' => "Informations de l'établissement mises à jour avec succès.",
            'etablissement' => $etablissement,
        ]);
    }
}
