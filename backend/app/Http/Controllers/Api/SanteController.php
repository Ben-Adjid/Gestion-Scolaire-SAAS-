<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Audit;
use App\Models\SupportDemande;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Tableau de santé de la plateforme (super administrateur). */
class SanteController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
        $this->middleware('role:super_admin');
    }

    public function index(): JsonResponse
    {
        $depuis = Carbon::now()->subDay();

        return response()->json([
            'utilisateurs_par_role' => User::withoutGlobalScopes()
                ->selectRaw('role, COUNT(*) AS nombre')->groupBy('role')->pluck('nombre', 'role'),
            'connexions_24_heures' => Audit::where('action', 'connexion')->where('created_at', '>=', $depuis)->count(),
            'echecs_connexion_24_heures' => Audit::where('action', 'connexion_echec')->where('created_at', '>=', $depuis)->count(),
            'erreurs_serveur_24_heures' => DB::table('erreurs_serveur')->where('derniere_fois', '>=', $depuis)->count(),
            'support_ouvert' => SupportDemande::whereIn('statut', ['ouverte', 'en_cours'])->count(),
            'dernieres_erreurs' => DB::table('erreurs_serveur')->orderByDesc('derniere_fois')->limit(5)
                ->get(['message', 'occurrences', 'derniere_fois'])
                ->map(fn ($e) => ['message' => mb_strimwidth((string) $e->message, 0, 140, '…'), 'occurrences' => $e->occurrences, 'derniere_fois' => $e->derniere_fois]),
        ]);
    }
}
