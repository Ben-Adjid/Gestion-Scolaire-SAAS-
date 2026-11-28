<?php

namespace App\Console\Commands;

use App\Models\Etablissement;
use Illuminate\Console\Command;

/**
 * Passe en « expire » les établissements dont la période de grâce est terminée :
 * date de fin + délai de grâce (3 jours) dépassée. Pendant la grâce, l'école est alertée mais reste accessible.
 */
class ExpirerAbonnements extends Command
{
    protected $signature = 'abonnements:expirer';

    protected $description = 'Suspend l\'accès des abonnements échus depuis plus de 3 jours (fin de la période de grâce).';

    public function handle(): int
    {
        $total = Etablissement::query()
            ->whereIn('statut_abonnement', ['actif', 'essai'])
            ->whereNotNull('abonnement_fin')
            ->whereDate('abonnement_fin', '<', today()->subDays(Etablissement::DELAI_GRACE_JOURS))
            ->update(['statut_abonnement' => 'expire']);

        $this->info("{$total} abonnement(s) expiré(s).");

        return self::SUCCESS;
    }
}
