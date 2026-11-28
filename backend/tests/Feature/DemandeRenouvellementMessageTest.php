<?php

namespace Tests\Feature;

use App\Mail\NouvelleDemandeRenouvellement;
use App\Models\Etablissement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Renouvellement : message de l'école avec son reçu, alerte immédiate des Super Admin. */
class DemandeRenouvellementMessageTest extends TestCase
{
    use RefreshDatabase;

    private Etablissement $etab;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'paiements.virement.banque' => 'Banque test',
            'paiements.virement.titulaire' => 'Gestion Scolaire',
            'paiements.virement.compte' => 'SN001234',
        ]);
        $this->etab = Etablissement::create(['nom' => 'École Message', 'plan' => 'standard', 'statut_abonnement' => 'expire', 'annee_scolaire' => '2026-2027']);
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'etablissement_id' => $this->etab->id]));
    }

    private function soumettre(array $donnees = []): \Illuminate\Testing\TestResponse
    {
        return $this->post('/api/abonnement/demandes', $donnees + [
            'plan' => 'vip', 'duree_mois' => 1, 'mode_paiement' => 'virement', 'reference' => 'DEPOT-'.uniqid(),
            'justificatif' => UploadedFile::fake()->createWithContent('recu.pdf', '%PDF-1.4 recu'),
        ], ['Accept' => 'application/json']);
    }

    public function test_le_message_et_le_recu_sont_enregistres_et_les_super_admin_sont_alertes(): void
    {
        Mail::fake();
        User::factory()->create(['role' => 'super_admin', 'etablissement_id' => null, 'email' => 'plateforme@exemple.test']);

        $this->soumettre(['message' => 'Dépôt effectué à la banque ce matin, reçu joint.'])
            ->assertCreated()
            ->assertJsonPath('demande.message_client', 'Dépôt effectué à la banque ce matin, reçu joint.');

        Mail::assertQueued(NouvelleDemandeRenouvellement::class, fn ($m) => $m->hasTo('plateforme@exemple.test'));
    }

    public function test_une_demande_sans_recu_est_refusee(): void
    {
        $this->soumettre(['justificatif' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('justificatif');
    }

    public function test_l_echec_de_l_alerte_n_annule_pas_la_demande(): void
    {
        User::factory()->create(['role' => 'super_admin', 'etablissement_id' => null, 'email' => 'plateforme2@exemple.test']);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP indisponible'));

        $this->soumettre()->assertCreated();
        $this->assertDatabaseHas('demandes_abonnement', ['etablissement_id' => $this->etab->id, 'statut' => 'en_attente']);
    }
}
