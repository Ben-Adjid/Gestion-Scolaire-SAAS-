<?php

namespace Tests\Feature;

use App\Mail\RelanceAbonnement;
use App\Models\AbonnementPaiement;
use App\Models\Etablissement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Abonnement : activation manuelle, alertes à l'échéance, délai de grâce de 3 jours avant suspension. */
class AbonnementGraceManuelTest extends TestCase
{
    use RefreshDatabase;

    private function ecole(?string $fin, string $statut = 'actif'): Etablissement
    {
        return Etablissement::create([
            'nom' => 'École Grâce', 'plan' => 'vip', 'statut_abonnement' => $statut,
            'abonnement_fin' => $fin, 'annee_scolaire' => '2026-2027', 'telephone' => '+221770000000',
        ]);
    }

    public function test_l_acces_reste_ouvert_jusqu_au_troisieme_jour_apres_la_fin(): void
    {
        $dansLaGrace = $this->ecole(today()->subDays(3)->toDateString());
        $this->assertTrue($dansLaGrace->isActif());
        $this->assertTrue($dansLaGrace->enPeriodeDeGrace());

        $expire = $this->ecole(today()->subDays(4)->toDateString());
        $this->assertFalse($expire->isActif());
        $this->assertFalse($expire->enPeriodeDeGrace());
    }

    public function test_pendant_le_jour_de_fin_l_ecole_est_active_sans_etre_en_grace(): void
    {
        $ecole = $this->ecole(today()->toDateString());

        $this->assertTrue($ecole->isActif());
        $this->assertFalse($ecole->enPeriodeDeGrace());
    }

    public function test_la_commande_d_expiration_ne_suspend_qu_apres_la_grace(): void
    {
        $dansLaGrace = $this->ecole(today()->subDays(3)->toDateString());
        $echu = $this->ecole(today()->subDays(4)->toDateString());

        $this->artisan('abonnements:expirer')->assertSuccessful();

        $this->assertSame('actif', $dansLaGrace->fresh()->statut_abonnement);
        $this->assertSame('expire', $echu->fresh()->statut_abonnement);
    }

    public function test_l_ecole_en_grace_recoit_les_donnees_de_son_bandeau(): void
    {
        $dansLaGrace = $this->ecole(today()->subDays(2)->toDateString());
        $donnees = $dansLaGrace->toArray();

        $this->assertTrue($donnees['en_periode_de_grace']);
        $this->assertSame(today()->addDay()->toDateString(), $donnees['acces_jusqu_au']);

        $normale = $this->ecole(today()->addDays(30)->toDateString());
        $this->assertFalse($normale->toArray()['en_periode_de_grace']);
    }

    public function test_une_ecole_en_grace_accede_a_l_application_et_une_ecole_echue_est_bloquee(): void
    {
        $dansLaGrace = $this->ecole(today()->subDays(2)->toDateString());
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'etablissement_id' => $dansLaGrace->id]));
        $this->getJson('/api/etudiants')->assertOk();

        $echu = $this->ecole(today()->subDays(5)->toDateString());
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'etablissement_id' => $echu->id]));
        $this->getJson('/api/etudiants')->assertForbidden()->assertJsonPath('code', 'subscription_inactive');
    }

    public function test_les_alertes_partent_le_jour_de_l_echeance_puis_pendant_la_grace(): void
    {
        Mail::fake();
        $ecole = $this->ecole(today()->toDateString());
        $ecole->update(['statut_abonnement' => 'actif']);
        User::factory()->create(['role' => 'admin', 'etablissement_id' => $ecole->id, 'email' => 'admin.grace@exemple.test']);

        $this->artisan('abonnements:relances')->assertSuccessful();

        Mail::assertQueued(RelanceAbonnement::class, fn ($m) => $m->joursAvant === 0 && $m->hasTo('admin.grace@exemple.test'));
    }

    public function test_pas_d_alerte_apres_la_grace(): void
    {
        Mail::fake();
        $ecole = $this->ecole(today()->subDays(4)->toDateString());
        User::factory()->create(['role' => 'admin', 'etablissement_id' => $ecole->id, 'email' => 'admin.echu@exemple.test']);

        $this->artisan('abonnements:relances');

        Mail::assertNotQueued(RelanceAbonnement::class, fn ($m) => $m->hasTo('admin.echu@exemple.test'));
    }

    public function test_activation_manuelle_fixe_les_dates_et_enregistre_le_paiement(): void
    {
        $ecole = $this->ecole(null, 'suspendu');
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin', 'etablissement_id' => null]));

        $this->postJson("/api/super-admin/etablissements/{$ecole->id}/activer", [
            'plan' => 'entreprise', 'date_debut' => '2026-11-01', 'date_fin' => '2027-10-31',
            'montant' => 100000, 'mode_paiement' => 'virement', 'reference' => 'VIR-2026-11',
        ])->assertOk();

        $ecole->refresh();
        $this->assertSame('actif', $ecole->statut_abonnement);
        $this->assertSame('2026-11-01', $ecole->abonnement_debut->toDateString());
        $this->assertSame('2027-10-31', $ecole->abonnement_fin->toDateString());
        $this->assertSame('entreprise', $ecole->plan);
        $this->assertDatabaseHas('abonnement_paiements', ['etablissement_id' => $ecole->id, 'montant' => 100000, 'reference' => 'VIR-2026-11']);
    }

    public function test_prolongation_par_une_date_de_fin_plus_tardive(): void
    {
        $ecole = $this->ecole(today()->addDays(10)->toDateString());
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin', 'etablissement_id' => null]));

        $this->postJson("/api/super-admin/etablissements/{$ecole->id}/activer", [
            'plan' => 'vip', 'date_debut' => today()->toDateString(), 'date_fin' => today()->addYear()->toDateString(),
        ])->assertOk();

        $this->assertSame(today()->addYear()->toDateString(), $ecole->fresh()->abonnement_fin->toDateString());
        $this->assertSame(0, AbonnementPaiement::count(), 'Sans montant, aucun paiement n\'est créé.');
    }

    public function test_activation_refuse_une_fin_avant_le_debut(): void
    {
        $ecole = $this->ecole(null, 'suspendu');
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin', 'etablissement_id' => null]));

        $this->postJson("/api/super-admin/etablissements/{$ecole->id}/activer", [
            'plan' => 'vip', 'date_debut' => '2026-11-10', 'date_fin' => '2026-11-01',
        ])->assertStatus(422)->assertJsonValidationErrors('date_fin');
    }

    public function test_seul_le_super_admin_peut_activer(): void
    {
        $ecole = $this->ecole(null, 'suspendu');
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'etablissement_id' => $ecole->id]));

        $this->postJson("/api/super-admin/etablissements/{$ecole->id}/activer", [
            'plan' => 'vip', 'date_debut' => '2026-11-01', 'date_fin' => '2027-11-01',
        ])->assertForbidden();
    }
}
