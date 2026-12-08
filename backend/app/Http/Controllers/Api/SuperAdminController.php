<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Etablissement;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * SuperAdminController : outils de la plateforme (support, annonces, erreurs serveur, journal).
 * Le super administrateur gère l'unique établissement comme les autres rôles ; ces outils
 * ne concernent que la plateforme elle-même. Accessible uniquement au rôle super_admin.
 */
class SuperAdminController extends Controller
{
    // ──────────────────────────────────────────────
    // SUPPORT ET ANNONCES
    // ──────────────────────────────────────────────

    /** Toutes les demandes de support envoyées par l'école. */
    public function supportIndex(): JsonResponse
    {
        return response()->json(
            \App\Models\SupportDemande::with(['auteur:id,name', 'etablissement:id,nom'])->latest('id')->get()
        );
    }

    /** Répond à une demande de support et met à jour son statut. */
    public function supportRepondre(Request $request, \App\Models\SupportDemande $demande): JsonResponse
    {
        $data = $request->validate([
            'statut' => ['required', Rule::in(\App\Models\SupportDemande::STATUTS)],
            'reponse' => 'nullable|string|max:3000',
        ]);

        $demande->update($data);

        \App\Services\AuditLogger::log($request->user(), 'support_repondu', 'SupportDemande', $demande->id,
            "Demande « {$demande->sujet} » : {$data['statut']}");

        return response()->json(['message' => 'Demande mise à jour.', 'demande' => $demande->fresh()]);
    }

    /** Envoie une annonce aux administrateurs de l'école. */
    public function annoncer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'titre' => 'required|string|max:255',
            'contenu' => 'required|string|max:5000',
        ]);

        $envoyes = 0;
        foreach (Etablissement::all() as $etablissement) {
            $destinataires = User::where('etablissement_id', $etablissement->id)->where('role', 'admin')->get();
            foreach ($destinataires as $destinataire) {
                \App\Models\Message::create([
                    'sender_id' => $request->user()->id,
                    'recipient_id' => $destinataire->id,
                    'subject' => $data['titre'],
                    'body' => $data['contenu'],
                    'type' => 'annonce',
                    'etablissement_id' => $etablissement->id,
                ]);
                $envoyes++;
            }
        }

        \App\Services\AuditLogger::log($request->user(), 'annonce_plateforme', 'SuperAdmin', null,
            "Annonce « {$data['titre']} » envoyée à {$envoyes} administrateur(s)");

        return response()->json(['message' => "Annonce envoyée à {$envoyes} administrateur(s).", 'destinataires' => $envoyes], 201);
    }

    // ──────────────────────────────────────────────
    // SURVEILLANCE ET JOURNAL
    // ──────────────────────────────────────────────

    /** Erreurs serveur regroupées, les plus récentes d'abord (surveillance de la production). */
    public function erreurs(Request $request): JsonResponse
    {
        return response()->json(
            DB::table('erreurs_serveur')
                ->orderByDesc('derniere_fois')
                ->paginate(min((int) $request->query('per_page', 25), 100))
        );
    }

    /** Marque une erreur comme résolue : elle disparaît de la liste et réapparaîtra si elle se reproduit. */
    public function resoudreErreur(Request $request, int $erreur): JsonResponse
    {
        $ligne = DB::table('erreurs_serveur')->where('id', $erreur)->first();
        abort_unless($ligne, 404);
        DB::table('erreurs_serveur')->where('id', $erreur)->delete();

        \App\Services\AuditLogger::log($request->user(), 'erreur_resolue', 'erreurs_serveur', $erreur,
            'Erreur marquée comme résolue : '.mb_substr($ligne->message, 0, 120));

        return response()->json(['message' => 'Erreur marquée comme résolue.']);
    }

    /** Journal des actions du super administrateur (support, annonces, erreurs résolues). */
    public function journal(Request $request): JsonResponse
    {
        $audits = \App\Models\Audit::query()
            ->with('user:id,name,email,role')
            ->whereHas('user', fn ($q) => $q->where('role', 'super_admin'))
            ->orderByDesc('created_at')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return response()->json($audits);
    }
}
