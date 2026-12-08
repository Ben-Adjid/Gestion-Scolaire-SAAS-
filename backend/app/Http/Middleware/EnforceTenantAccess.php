<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnforceTenantAccess
{
    /**
     * Enregistre l'établissement de l'utilisateur sur la requête : chaque requête est ensuite
     * filtrée sur cet établissement (les super administrateurs n'ont pas d'établissement).
     */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if ($user && ! $user->isSuperAdmin()) {
            $request->attributes->set('tenant_id', $user->etablissement_id);
        }

        return $next($request);
    }
}
