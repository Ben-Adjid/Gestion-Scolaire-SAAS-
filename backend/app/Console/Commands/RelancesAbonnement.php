<?php

namespace App\Console\Commands;

use App\Mail\RelanceAbonnement;
use App\Models\Etablissement;
use App\Models\User;
use App\Services\WhatsAppService;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Relances automatiques des abonnements, par e-mail et WhatsApp aux administrateurs :
 *  - avant l'échéance : à 7 et 3 jours ;
 *  - après l'échéance : le jour même, puis chaque jour de la période de grâce (3 jours).
 * Chaque relance est journalisée : une relance déjà envoyée n'est jamais renvoyée.
 * Le blocage de l'accès est fait par abonnements:expirer, à la fin de la période de grâce.
 */
class RelancesAbonnement extends Command
{
    protected $signature = 'abonnements:relances';

    protected $description = 'Envoie les relances d\'abonnement avant l\'échéance et pendant la période de grâce.';

    public function handle(WhatsAppService $whatsapp): int
    {
        $envoyees = 0;

        // Avant l'échéance : à 7 et 3 jours.
        foreach ([7, 3] as $jours) {
            $echeance = today()->addDays($jours);
            $this->relancerLesEcoles($echeance, $jours, $whatsapp, $envoyees, function (Etablissement $etablissement) use ($jours, $echeance) {
                return "Bonjour, l'abonnement de {$etablissement->nom} expire le {$echeance->format('d/m/Y')} "
                    ."(dans {$jours} jours). Renouvelez-le pour éviter toute suspension de l'espace.";
            });
        }

        // Après l'échéance : le jour même (0), puis chaque jour de la période de grâce (1 à 3).
        for ($retard = 0; $retard <= Etablissement::DELAI_GRACE_JOURS; $retard++) {
            $echeance = today()->subDays($retard);
            $joursAvant = -$retard;
            $this->relancerLesEcoles($echeance, $joursAvant, $whatsapp, $envoyees, function (Etablissement $etablissement) use ($retard, $echeance) {
                $acces = $etablissement->finAcces()?->format('d/m/Y');

                return $retard === 0
                    ? "Bonjour, l'abonnement de {$etablissement->nom} est arrivé à échéance aujourd'hui ({$echeance->format('d/m/Y')}). "
                        ."Sans renouvellement, l'accès sera suspendu après le {$acces}."
                    : "Bonjour, l'abonnement de {$etablissement->nom} est échu depuis {$retard} jour(s). "
                        ."L'accès sera suspendu après le {$acces} si aucun renouvellement n'est enregistré.";
            }, ['actif', 'essai']);
        }

        $this->info("{$envoyees} relance(s) envoyée(s).");

        return self::SUCCESS;
    }

    /** Relance les écoles dont la date de fin tombe sur $echeance, par e-mail puis WhatsApp. */
    private function relancerLesEcoles(\Illuminate\Support\Carbon $echeance, int $joursAvant, WhatsAppService $whatsapp, int &$envoyees, Closure $texte, array $statuts = ['actif']): void
    {
        Etablissement::query()
            ->whereIn('statut_abonnement', $statuts)
            ->whereDate('abonnement_fin', $echeance->toDateString())
            ->each(function (Etablissement $etablissement) use ($joursAvant, $echeance, $whatsapp, &$envoyees, $texte) {
                $corps = $texte($etablissement);

                $emails = User::withoutGlobalScopes()
                    ->where('etablissement_id', $etablissement->id)
                    ->where('role', 'admin')
                    ->pluck('email');

                $envoyees += $this->envoyerUneFois($etablissement, $echeance, $joursAvant, 'email', function () use ($emails, $etablissement, $joursAvant, $corps) {
                    foreach ($emails as $email) {
                        Mail::to($email)->queue(new RelanceAbonnement($etablissement, $joursAvant, $corps));
                    }

                    return $emails->isNotEmpty();
                });

                if ($etablissement->telephone) {
                    $envoyees += $this->envoyerUneFois($etablissement, $echeance, $joursAvant, 'whatsapp', fn () => $whatsapp->envoyer($etablissement->telephone, $corps));
                }
            });
    }

    /**
     * Réserve la relance dans le journal, l'envoie, puis la libère si l'envoi a échoué
     * (elle sera retentée à la prochaine exécution). Retourne 1 si envoyée, 0 sinon.
     */
    private function envoyerUneFois(Etablissement $etablissement, $echeance, int $jours, string $canal, Closure $envoi): int
    {
        $cle = [
            'etablissement_id' => $etablissement->id,
            'date_fin' => $echeance->toDateString(),
            'jours_avant' => $jours,
            'canal' => $canal,
        ];

        $reservee = DB::table('relances_abonnement')->insertOrIgnore($cle + ['envoye' => false, 'created_at' => now(), 'updated_at' => now()]);
        if ($reservee === 0) {
            return 0;
        }

        if ($envoi()) {
            DB::table('relances_abonnement')->where($cle)->update(['envoye' => true, 'updated_at' => now()]);

            return 1;
        }

        DB::table('relances_abonnement')->where($cle)->delete();

        return 0;
    }
}
