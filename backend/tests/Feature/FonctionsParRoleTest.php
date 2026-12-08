<?php

namespace Tests\Feature;

use App\Mail\NotificationParent;
use App\Models\Absence;
use App\Models\Classe;
use App\Models\Etablissement;
use App\Models\Etudiant;
use App\Models\FraisScolaire;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\Paiement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Fonctions ajoutées par rôle : rapprochement, relances, synthèse des notes, export, dossiers, sécurité, santé. */
class FonctionsParRoleTest extends TestCase
{
    use RefreshDatabase;

    private Etablissement $etab;

    protected function setUp(): void
    {
        parent::setUp();
        $this->etab = Etablissement::create([
            'nom' => 'École Rôles', 'plan' => 'vip', 'statut_abonnement' => 'actif', 'annee_scolaire' => '2026-2027',
        ]);
    }

    private function compte(string $role): User
    {
        return User::factory()->create(['role' => $role, 'etablissement_id' => $this->etab->id]);
    }

    private function eleve(array $attributs = []): Etudiant
    {
        return Etudiant::factory()->create($attributs + [
            'etablissement_id' => $this->etab->id,
            'classe_id' => Classe::factory()->create(['etablissement_id' => $this->etab->id])->id,
        ]);
    }

    private function frais(Etudiant $eleve, int $montant, ?int $joursDeRetard = null): FraisScolaire
    {
        return FraisScolaire::create([
            'etudiant_id' => $eleve->id,
            'etablissement_id' => $this->etab->id,
            'libelle' => 'Scolarité',
            'annee_scolaire' => '2026-2027',
            'montant' => $montant,
            'date_echeance' => $joursDeRetard === null ? null : now()->subDays($joursDeRetard)->toDateString(),
        ]);
    }

    private function paye(FraisScolaire $frais, Etudiant $eleve, int $montant): void
    {
        Paiement::create([
            'frais_scolaire_id' => $frais->id,
            'etudiant_id' => $eleve->id,
            'etablissement_id' => $this->etab->id,
            'montant' => $montant,
            'date_paiement' => now()->toDateString(),
            'mode_paiement' => 'especes',
            'statut' => 'completed',
        ]);
    }

    // ── Gestionnaire / agent comptable : rapprochement ────────────────────────

    public function test_le_rapprochement_compare_frais_et_encaissements(): void
    {
        $retard = $this->eleve();
        $fraisRetard = $this->frais($retard, 50000, 10);
        $this->paye($fraisRetard, $retard, 30000);
        $fraisRetard->update(['statut' => 'partial']);

        $solde = $this->eleve();
        $fraisSolde = $this->frais($solde, 10000);
        $this->paye($fraisSolde, $solde, 10000);
        $fraisSolde->update(['statut' => 'paid']);

        Sanctum::actingAs($this->compte('gestionnaire'));

        $res = $this->getJson('/api/frais-scolaires/rapprochement')->assertOk();

        $this->assertEquals(60000, $res->json('totaux.attendu'));
        $this->assertEquals(40000, $res->json('totaux.encaisse'));
        $this->assertEquals(1, $res->json('en_retard.nombre'));
        $this->assertEquals(20000, $res->json('en_retard.montant'));
        $this->assertEquals([], $res->json('incoherences'));
    }

    public function test_le_rapprochement_se_limite_a_l_annee_demandee(): void
    {
        $eleve = $this->eleve();
        $ancien = FraisScolaire::create(['etudiant_id' => $eleve->id, 'etablissement_id' => $this->etab->id, 'libelle' => 'A', 'annee_scolaire' => '2025-2026', 'montant' => 40000]);
        $this->paye($ancien, $eleve, 40000);
        $ancien->update(['statut' => 'paid']);
        $this->frais($eleve, 60000); // 2026-2027

        Sanctum::actingAs($this->compte('gestionnaire'));

        $this->getJson('/api/frais-scolaires/rapprochement?annee_scolaire=2026-2027')
            ->assertOk()
            ->assertJsonPath('totaux.attendu', 60000)
            ->assertJsonPath('totaux.encaisse', 0);
    }

    public function test_le_rapprochement_signale_un_statut_paye_sans_paiement(): void
    {
        $eleve = $this->eleve();
        $frais = $this->frais($eleve, 15000);
        $frais->update(['statut' => 'paid']);

        Sanctum::actingAs($this->compte('agent_comptable'));

        $this->getJson('/api/frais-scolaires/rapprochement')
            ->assertOk()
            ->assertJsonCount(1, 'incoherences');
    }

    public function test_le_rapprochement_reserve_a_la_finance(): void
    {
        Sanctum::actingAs($this->compte('secretaire'));
        $this->getJson('/api/frais-scolaires/rapprochement')->assertForbidden();
    }

    // ── Admin : relance des parents des frais en retard ───────────────────────

    public function test_l_admin_relance_les_parents_une_seule_fois_par_mois(): void
    {
        Mail::fake();

        $eleve = $this->eleve();
        $this->frais($eleve, 50000, 10);
        $parent = User::factory()->create(['role' => 'parent', 'email' => 'parent.relance@example.test', 'etablissement_id' => $this->etab->id]);
        $eleve->parents()->attach($parent->id, ['lien' => 'pere']);

        Sanctum::actingAs($this->compte('admin'));

        $this->postJson('/api/frais-scolaires/relancer')->assertOk()->assertJsonPath('relances', 1);
        $this->postJson('/api/frais-scolaires/relancer')->assertOk();

        Mail::assertQueued(NotificationParent::class, 1);
    }

    public function test_la_relance_ignore_les_frais_non_echus_ou_soldes(): void
    {
        Mail::fake();

        $eleve = $this->eleve();
        $this->frais($eleve, 50000, -5); // échéance dans le futur

        Sanctum::actingAs($this->compte('admin'));
        $this->postJson('/api/frais-scolaires/relancer')->assertOk()->assertJsonPath('relances', 0);

        Mail::assertNothingQueued();
    }

    public function test_seul_l_admin_peut_declencher_la_relance(): void
    {
        Sanctum::actingAs($this->compte('gestionnaire'));
        $this->postJson('/api/frais-scolaires/relancer')->assertForbidden();
    }

    // ── Proviseur / censeur : synthèse des notes ──────────────────────────────

    public function test_la_synthese_des_notes_valide_ne_compte_que_les_notes_validees(): void
    {
        $classe = Classe::factory()->create(['etablissement_id' => $this->etab->id]);
        $matiere = Matiere::factory()->create(['etablissement_id' => $this->etab->id]);
        $a = Etudiant::factory()->create(['etablissement_id' => $this->etab->id, 'classe_id' => $classe->id]);
        $b = Etudiant::factory()->create(['etablissement_id' => $this->etab->id, 'classe_id' => $classe->id]);

        Note::create(['etudiant_id' => $a->id, 'matiere_id' => $matiere->id, 'trimestre' => 1, 'type' => 'devoir', 'valeur' => 12, 'statut' => 'valide']);
        Note::create(['etudiant_id' => $b->id, 'matiere_id' => $matiere->id, 'trimestre' => 1, 'type' => 'devoir', 'valeur' => 8, 'statut' => 'valide']);
        Note::create(['etudiant_id' => $b->id, 'matiere_id' => $matiere->id, 'trimestre' => 1, 'type' => 'devoir', 'valeur' => 0, 'statut' => 'brouillon']);

        Sanctum::actingAs($this->compte('proviseur'));

        $this->getJson('/api/notes/synthese?trimestre=1')
            ->assertOk()
            ->assertJsonPath('0.nombre_notes', 2)
            ->assertJsonPath('0.moyenne', 10)
            ->assertJsonPath('0.taux_reussite', 50);
    }

    public function test_la_synthese_des_notes_refuse_le_secretariat(): void
    {
        Sanctum::actingAs($this->compte('secretaire'));
        $this->getJson('/api/notes/synthese')->assertForbidden();
    }

    // ── Surveillant : export CSV des absences du jour ─────────────────────────

    public function test_le_surveillant_exporte_les_absents_du_jour_en_csv(): void
    {
        $eleve = $this->eleve(['nom' => 'Dupont', 'prenom' => 'Awa']);
        Absence::create(['etudiant_id' => $eleve->id, 'date' => now()->toDateString(), 'type' => 'absence', 'justifie' => false]);

        Sanctum::actingAs($this->compte('surveillant'));

        $res = $this->get('/api/absences/export-jour?date='.now()->toDateString())->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));
        $contenu = $res->streamedContent();
        $this->assertStringContainsString('Dupont', $contenu);
        $this->assertStringContainsString('Absence', $contenu);
    }

    public function test_l_export_des_absences_refuse_l_enseignant(): void
    {
        Sanctum::actingAs($this->compte('enseignant'));
        $this->get('/api/absences/export-jour')->assertForbidden();
    }

    // ── Secrétariat : dossiers incomplets ─────────────────────────────────────

    public function test_les_dossiers_incomplets_listent_les_eleves_sans_classe_ou_sans_parent(): void
    {
        $incomplet = Etudiant::factory()->create(['etablissement_id' => $this->etab->id, 'classe_id' => null]);
        $complet = $this->eleve(['date_naissance' => '2012-05-01']);
        $parent = User::factory()->create(['role' => 'parent', 'etablissement_id' => $this->etab->id]);
        $complet->parents()->attach($parent->id, ['lien' => 'mere']);

        Sanctum::actingAs($this->compte('secretaire'));

        $res = $this->getJson('/api/etudiants/dossiers-incomplets')->assertOk();
        $ids = collect($res->json('dossiers'))->pluck('id');

        $this->assertTrue($ids->contains($incomplet->id));
        $this->assertFalse($ids->contains($complet->id));
        $this->assertContains('sans classe', collect($res->json('dossiers'))->firstWhere('id', $incomplet->id)['manques']);
    }

    public function test_les_dossiers_incomplets_refusent_le_gestionnaire(): void
    {
        Sanctum::actingAs($this->compte('gestionnaire'));
        $this->getJson('/api/etudiants/dossiers-incomplets')->assertForbidden();
    }

    // ── Responsable IT : échecs de connexion et dernières connexions ─────────

    public function test_un_echec_de_connexion_est_journalise_et_visible_du_responsable_it(): void
    {
        $compte = $this->compte('enseignant');

        $this->postJson('/api/login', ['email' => $compte->email, 'password' => 'mauvais-mot-de-passe'])
            ->assertStatus(422);

        $this->assertDatabaseHas('audits', ['action' => 'connexion_echec', 'etablissement_id' => $this->etab->id]);

        Sanctum::actingAs($this->compte('responsable_it'));
        $this->getJson('/api/securite/connexions')
            ->assertOk()
            ->assertJsonPath('echecs_7_jours', 1);
    }

    public function test_le_journal_de_securite_refuse_la_direction_pedagogique(): void
    {
        Sanctum::actingAs($this->compte('proviseur'));
        $this->getJson('/api/securite/connexions')->assertForbidden();
    }

    // ── Super administrateur : santé de la plateforme ─────────────────────────

    public function test_le_super_admin_voit_la_sante_de_la_plateforme(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin', 'etablissement_id' => null]));

        $this->getJson('/api/super-admin/sante')
            ->assertOk()
            ->assertJsonStructure([
                'utilisateurs_par_role',
                'connexions_24_heures',
                'echecs_connexion_24_heures',
                'erreurs_serveur_24_heures',
                'support_ouvert',
                'dernieres_erreurs',
            ]);
    }

    public function test_la_sante_plateforme_refuse_l_admin_d_ecole(): void
    {
        Sanctum::actingAs($this->compte('admin'));
        $this->getJson('/api/super-admin/sante')->assertForbidden();
    }
}
