<?php

namespace App\Mail;

use App\Models\Etablissement;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** E-mail transactionnel : relance avant l'échéance (joursAvant > 0), échéance du jour (0) ou retard (négatif). */
class RelanceAbonnement extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Etablissement $etablissement,
        public int $joursAvant,
        public string $corps,
    ) {}

    public function build(): self
    {
        $sujet = match (true) {
            $this->joursAvant > 0 => "Votre abonnement expire dans {$this->joursAvant} jours",
            $this->joursAvant === 0 => 'Votre abonnement est arrivé à échéance',
            default => 'Votre abonnement est échu : accès bientôt suspendu',
        };

        return $this->subject($sujet)->html(nl2br(e($this->corps)));
    }
}
