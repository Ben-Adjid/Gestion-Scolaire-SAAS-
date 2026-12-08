<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Creneau;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\Matiere;
use App\Models\Pointage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PointageManuelTest extends TestCase
{
    use RefreshDatabase;

    /** Lundi 1er septembre 2025 : cours de 08:00 à 09:00. */
    private function cours(): array
    {
        $enseignant = Enseignant::factory()->create();
        $user = User::factory()->create(['role' => 'enseignant', 'enseignant_id' => $enseignant->id]);
        $creneau = Creneau::create(['heure_debut' => '08:00', 'heure_fin' => '09:00', 'ordre' => 1]);
        $edt = EmploiDuTemps::create([
            'classe_id' => Classe::factory()->create()->id,
            'matiere_id' => Matiere::factory()->create()->id,
            'enseignant_id' => $enseignant->id,
            'jour' => 1,
            'creneau_id' => $creneau->id,
        ]);

        return ['enseignant' => $enseignant, 'user' => $user, 'edt' => $edt];
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        return $admin;
    }

    public function test_l_admin_corrige_un_debut_oublie_avec_motif_et_journal(): void
    {
        $ctx = $this->cours();
        $admin = $this->admin();

        $this->postJson('/api/pointages/manuel', [
            'emploi_du_temps_id' => $ctx['edt']->id,
            'date' => '2025-09-01',
            'type' => 'debut',
            'statut' => 'a_l_heure',
            'motif' => 'Oubli signalé par l’enseignant',
        ])->assertOk();

        $this->assertDatabaseHas('pointages', [
            'enseignant_id' => $ctx['enseignant']->id,
            'emploi_du_temps_id' => $ctx['edt']->id,
            'type' => 'debut',
            'manuel' => true,
            'saisi_par' => $admin->id,
        ]);
        $this->assertDatabaseHas('audits', ['action' => 'pointage_manuel', 'module' => 'Pointage']);
    }

    public function test_un_enseignant_ne_peut_pas_corriger_son_propre_pointage(): void
    {
        $ctx = $this->cours();
        Sanctum::actingAs($ctx['user']);

        $this->postJson('/api/pointages/manuel', [
            'emploi_du_temps_id' => $ctx['edt']->id,
            'date' => '2025-09-01',
            'type' => 'debut',
            'statut' => 'a_l_heure',
            'motif' => 'Tentative',
        ])->assertForbidden();
    }

    public function test_la_correction_refuse_un_doublon_et_un_mauvais_jour(): void
    {
        $ctx = $this->cours();
        $this->admin();

        $base = ['emploi_du_temps_id' => $ctx['edt']->id, 'type' => 'debut', 'statut' => 'retard', 'motif' => 'Correction'];

        $this->postJson('/api/pointages/manuel', $base + ['date' => '2025-09-01'])->assertOk();
        $this->postJson('/api/pointages/manuel', $base + ['date' => '2025-09-01'])->assertStatus(422);

        // Le cours a lieu le lundi : un mardi est refusé.
        $this->postJson('/api/pointages/manuel', $base + ['date' => '2025-09-02'])->assertStatus(422);
    }

    public function test_la_vue_par_cours_signale_le_debut_manquant_puis_le_clot(): void
    {
        $ctx = $this->cours();
        $this->admin();

        // La fenêtre de début (07:45 – 08:15) est encore ouverte à 07:50 : rien n'est manquant.
        $this->travelTo('2025-09-01 07:50:00');
        $this->getJson('/api/pointages/par-cours?date=2025-09-01')
            ->assertOk()
            ->assertJsonPath('cours.0.debut_manquant', false)
            ->assertJsonPath('cours.0.debut', null);

        $this->travelTo('2025-09-01 08:20:00');
        $this->getJson('/api/pointages/par-cours?date=2025-09-01')
            ->assertJsonPath('cours.0.debut_manquant', true);
    }

    public function test_a_traiter_compte_les_debuts_de_cours_sans_pointage(): void
    {
        $this->cours();
        $this->admin();

        $this->travelTo('2025-09-01 08:30:00');
        $this->getJson('/api/a-traiter')
            ->assertOk()
            ->assertJsonFragment(['libelle' => 'Débuts de cours sans pointage (aujourd’hui)', 'nombre' => 1]);
    }
}
