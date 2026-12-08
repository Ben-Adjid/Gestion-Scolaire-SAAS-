<?php

namespace Tests\Feature;

use App\Mail\RecuAbonnementEcole;
use App\Models\AbonnementPaiement;
use App\Models\Classe;
use App\Models\DemandeAbonnement;
use App\Models\Etablissement;
use App\Models\Etudiant;
use App\Models\FraisScolaire;
use App\Models\ParametrePlateforme;
use App\Models\User;
use App\Services\NumeroRecu;
use App\Services\RecuPaiement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Reçus personnalisés, numérotés par école, envoyés automatiquement ; comptes de paiement gérés par la plateforme. */
class RecusPersonnalisesTest extends TestCase
{
    use RefreshDatabase;

    private function gestionnaireAvecFrais(string $annee = '2026-2027'): array
    {
        $gestionnaire = User::factory()->create(['role' => 'gestionnaire']);
        $eleve = Etudiant::factory()->create(['classe_id' => Classe::factory()->create()->id]);
        $frais = FraisScolaire::create([
            'etudiant_id' => $eleve->id, 'etablissement_id' => $gestionnaire->etablissement_id,
            'libelle' => 'Scolarité', 'annee_scolaire' => $annee, 'montant' => 50000,
        ]);

        return [$gestionnaire, $frais];
    }

    public function test_la_numerotation_est_propre_a_chaque_ecole_et_repart_chaque_annee(): void
    {
        $a = Etablissement::create(['nom' => 'École A', 'plan' => 'standard', 'statut_abonnement' => 'actif'])->id;
        $b = Etablissement::create(['nom' => 'École B', 'plan' => 'standard', 'statut_abonnement' => 'actif'])->id;

        $this->assertSame('REC-2026-0001', NumeroRecu::attribuer($a, 'REC', '2026-2027'));
        $this->assertSame('REC-2026-0002', NumeroRecu::attribuer($a, 'REC', '2026-2027'));
        $this->assertSame('REC-2026-0001', NumeroRecu::attribuer($b, 'REC', '2026-2027'));
        $this->assertSame('ECOLEA-2027-0001', NumeroRecu::attribuer($a, 'ecole-a', '2027-2028'));
    }

    public function test_un_encaissement_recoit_un_numero_et_le_recu_affiche_l_annee_du_frais(): void
    {
        [$gestionnaire, $frais] = $this->gestionnaireAvecFrais('2026-2027');
        $gestionnaire->etablissement()->update(['recu_prefixe' => 'LIC', 'annee_scolaire' => '2025-2026']);
        Sanctum::actingAs($gestionnaire);

        $this->postJson("/api/frais-scolaires/{$frais->id}/paiements", [
            'montant' => 20000, 'date_paiement' => now()->toDateString(), 'mode' => 'especes', 'payeur_nom' => 'M. Test',
        ])->assertCreated();

        $paiement = $frais->paiements()->firstOrFail();
        $this->assertSame('LIC-2026-0001', $paiement->numero_recu);

        $donnees = RecuPaiement::donnees($paiement);
        $this->assertSame('LIC-2026-0001', $donnees['numero']);
        $this->assertSame('2026-2027', $donnees['ecole']['anneeScolaire']);
    }

    public function test_le_reçu_affiche_signature_rib_mentions_et_respecte_le_choix_du_logo(): void
    {
        Storage::fake('public');
        [$gestionnaire, $frais] = $this->gestionnaireAvecFrais();
        // Seul l'administrateur de l'école peut modifier ses réglages.
        $admin = User::factory()->create(['role' => 'admin', 'etablissement_id' => $gestionnaire->etablissement_id]);
        Sanctum::actingAs($admin);

        $this->post('/api/etablissement', [
            'nom' => 'École reçus',
            'annee_scolaire' => '2026-2027',
            'recu_rib' => 'RIB 00012 3456789 Banque test',
            'recu_mentions' => 'Paiement non remboursable.',
            'recu_afficher_logo' => '0',
            'recu_signature' => UploadedFile::fake()->image('cachet.png', 80, 80),
        ], ['Accept' => 'application/json'])->assertOk();

        $etab = Etablissement::find($gestionnaire->etablissement_id);
        $this->assertNotNull($etab->recu_signature_path);
        $this->assertStringStartsWith('uploads/signatures/', $etab->recu_signature_path);

        Sanctum::actingAs($gestionnaire);
        $this->postJson("/api/frais-scolaires/{$frais->id}/paiements", [
            'montant' => 1000, 'date_paiement' => now()->toDateString(), 'mode' => 'cheque',
        ])->assertCreated();

        $donnees = RecuPaiement::donnees($frais->paiements()->firstOrFail());
        $this->assertNull($donnees['ecole']['logo']);
        $this->assertSame('RIB 00012 3456789 Banque test', $donnees['ecole']['rib']);
        $this->assertSame('Paiement non remboursable.', $donnees['ecole']['mentions']);
        $this->assertNotNull($donnees['ecole']['signature']);
        $this->assertStringStartsWith('data:image/', $donnees['ecole']['signature']);
    }

    public function test_un_prefixe_invalide_est_refuse(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        $this->post('/api/etablissement', [
            'nom' => 'École', 'annee_scolaire' => '2026-2027', 'recu_prefixe' => 'LIC-2026!',
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('recu_prefixe');
    }

    public function test_l_inscription_avec_frais_encaisse_emet_un_recu_numerote_aux_parents(): void
    {
        Mail::fake();
        // Le compte parent (espace parent) est réservé à la formule VIP et plus.
        $etab = Etablissement::create(['nom' => 'École inscriptions', 'plan' => 'vip', 'statut_abonnement' => 'actif', 'recu_prefixe' => 'EIN']);
        $classe = Classe::factory()->create(['etablissement_id' => $etab->id]);
        Sanctum::actingAs(User::factory()->create(['role' => 'secretaire', 'etablissement_id' => $etab->id]));

        $reponse = $this->postJson('/api/inscriptions', [
            'nom' => 'Mahamat', 'prenom' => 'Zara', 'classe_id' => $classe->id, 'annee_scolaire' => '2026-2027',
            'date_inscription' => now()->toDateString(), 'statut' => 'active', 'type' => 'nouveau',
            'parent' => ['nom' => 'Hawa Mahamat', 'email' => 'parent.zara@famille.test', 'lien' => 'mere'],
            'frais_inscription' => 15000, 'mode_frais_inscription' => 'especes', 'payeur_frais_inscription' => 'Hawa Mahamat',
        ])->assertCreated();

        $this->assertSame('EIN-2026-0001', $reponse->json('paiement.numero_recu'));
        $this->assertEquals(15000, $reponse->json('paiement.montant'));

        $frais = FraisScolaire::where('libelle', "Frais d'inscription")->firstOrFail();
        $this->assertSame(0.0, (float) $frais->reste);

        Mail::assertQueued(\App\Mail\PaymentReceiptMail::class, fn ($mail) => $mail->hasTo('parent.zara@famille.test'));
    }

    public function test_seul_l_admin_fixe_les_frais_d_inscription_par_niveau(): void
    {
        $etab = Etablissement::create(['nom' => 'École niveaux', 'plan' => 'standard', 'statut_abonnement' => 'actif']);
        $secretaire = User::factory()->create(['role' => 'secretaire', 'etablissement_id' => $etab->id]);
        $admin = User::factory()->create(['role' => 'admin', 'etablissement_id' => $etab->id]);
        $charge = ['niveaux' => ['6ème' => 15000, 'Seconde' => 25000, 'Terminale' => 0]];

        Sanctum::actingAs($secretaire);
        $this->putJson('/api/etablissement/frais-inscription', $charge)->assertForbidden();

        Sanctum::actingAs($admin);
        $this->putJson('/api/etablissement/frais-inscription', $charge)->assertOk();

        $this->assertSame(['6ème' => 15000, 'Seconde' => 25000], $etab->fresh()->frais_inscription_niveaux);
        $this->getJson('/api/etablissement')->assertOk()
            ->assertJsonPath('frais_inscription_niveaux.6ème', 15000);
    }

    /** Enregistre les comptes de la plateforme, en tant que super admin. */
    private function enregistrerComptes(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin', 'etablissement_id' => null]));
        $this->putJson('/api/super-admin/coordonnees-paiement', $this->charge())->assertOk();
    }

    /** Charge utile de la console : deux comptes (Orange Money et une banque) et l'émetteur. */
    private function charge(): array
    {
        return [
            'comptes' => [
                ['id' => 'orange-1', 'mode' => 'mobile_money', 'libelle' => 'Orange Money', 'numero' => '+221 77 000 00 00', 'titulaire' => 'EduGestion', 'actif' => true],
                ['id' => 'wave-1', 'mode' => 'mobile_money', 'libelle' => 'Wave', 'numero' => '+221 78 000 00 00', 'actif' => false],
                ['id' => 'banque-1', 'mode' => 'virement', 'libelle' => 'Banque test', 'banque' => 'Banque test', 'compte' => 'SN001', 'actif' => true],
            ],
            'emetteur' => ['nom' => 'EduGestion', 'email' => 'contact@edugestion.test'],
        ];
    }
}
