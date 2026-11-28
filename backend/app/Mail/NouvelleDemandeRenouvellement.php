<?php

namespace App\Mail;

use App\Models\DemandeAbonnement;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Alerte aux Super Admin : une école vient de soumettre son paiement de renouvellement.
 * Le justificatif n'est pas joint (document privé) : il se consulte dans la page Abonnements.
 */
class NouvelleDemandeRenouvellement extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public DemandeAbonnement $demande)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Nouveau paiement à valider : '.($this->demande->etablissement?->nom ?? 'école'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.nouvelle-demande', with: [
            'd' => $this->demande,
            'lien' => rtrim((string) config('app.frontend_url'), '/').'/super-admin/abonnements',
        ]);
    }
}
