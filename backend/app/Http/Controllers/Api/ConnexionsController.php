<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Audit;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Journal de sécurité : échecs de connexion récents et dernière connexion de chaque compte. */
class ConnexionsController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
        $this->middleware('role:admin,responsable_it');
    }

    public function index(Request $request): JsonResponse
    {
        $etablissement = (int) $request->user()->etablissement_id;
        $depuis = Carbon::now()->subDays(7);

        // Seules les entrées de l'établissement de l'utilisateur sont visibles (les tentatives sur un compte
        // inconnu n'ont pas d'établissement et ne sont donc pas exposées aux écoles).
        $perimetre = fn ($q) => $q->where('etablissement_id', $etablissement);

        $echecs = Audit::where('action', 'connexion_echec')
            ->where('created_at', '>=', $depuis)
            ->where($perimetre)
            ->orderByDesc('created_at');

        $dernieres = Audit::where('action', 'connexion')
            ->whereNotNull('user_id')
            ->where($perimetre)
            ->orderByDesc('created_at')
            ->get()
            ->unique('user_id')
            ->take(50)
            ->values();

        $comptes = User::whereIn('id', $dernieres->pluck('user_id'))->get(['id', 'name', 'role'])->keyBy('id');

        return response()->json([
            'echecs_7_jours' => (clone $echecs)->count(),
            'derniers_echecs' => (clone $echecs)->limit(30)->get(['created_at', 'ip', 'description'])
                ->map(fn ($a) => ['date' => $a->created_at->format('d/m/Y H:i'), 'ip' => $a->ip, 'detail' => $a->description]),
            'dernieres_connexions' => $dernieres->map(fn ($a) => [
                'nom' => $comptes[$a->user_id]->name ?? '—',
                'role' => $comptes[$a->user_id]->role ?? '—',
                'date' => $a->created_at->format('d/m/Y H:i'),
                'ip' => $a->ip,
            ])->values(),
        ]);
    }
}
