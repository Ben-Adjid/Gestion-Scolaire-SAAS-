<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Creneau;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\Etablissement;
use App\Models\Matiere;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PointageTest extends TestCase
{
    use RefreshDatabase;

    private function makeEnseignant(int $jour = 1, string $heure = '08:00'): array
    {
        $classe = Classe::factory()->create();
        $matiere = Matiere::factory()->create();
        $enseignant = Enseignant::factory()->create();
        $user = User::factory()->create(['role' => 'enseignant', 'enseignant_id' => $enseignant->id]);

        $creneau = Creneau::create(['heure_debut' => $heure, 'heure_fin' => '09:00', 'ordre' => 1]);

        $edt = EmploiDuTemps::create([
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
            'enseignant_id' => $enseignant->id,
            'jour' => $jour,
            'creneau_id' => $creneau->id,
        ]);

        return ['user' => $user, 'edt' => $edt, 'code' => $enseignant->code_pointe];
    }

    public function test_refuse_pointage_trop_tot(): void
    {
        $ctx = $this->makeEnseignant(1, '08:00');
        Sanctum::actingAs($ctx['user']);

        $this->travelTo('2025-09-01 07:00:00');

        $this->postJson('/api/pointages', ['emploi_du_temps_id' => $ctx['edt']->id, 'code' => $ctx['code']])->assertStatus(422);
    }

    public function test_refuse_pointage_trop_tard(): void
    {
        $ctx = $this->makeEnseignant(1, '08:00');
        Sanctum::actingAs($ctx['user']);

        $this->travelTo('2025-09-01 08:20:00');

        $this->postJson('/api/pointages', ['emploi_du_temps_id' => $ctx['edt']->id, 'code' => $ctx['code']])->assertStatus(422);
    }

    public function test_pointage_a_l_heure(): void
    {
        $ctx = $this->makeEnseignant(1, '08:00');
        Sanctum::actingAs($ctx['user']);

        $this->travelTo('2025-09-01 07:50:00');

        $this->postJson('/api/pointages', ['emploi_du_temps_id' => $ctx['edt']->id, 'code' => $ctx['code']])
            ->assertOk()
            ->assertJsonPath('pointage.statut', 'a_l_heure');
    }

    public function test_pointage_en_retard(): void
    {
        $ctx = $this->makeEnseignant(1, '08:00');
        Sanctum::actingAs($ctx['user']);

        $this->travelTo('2025-09-01 08:05:00');

        $this->postJson('/api/pointages', ['emploi_du_temps_id' => $ctx['edt']->id, 'code' => $ctx['code']])
            ->assertOk()
            ->assertJsonPath('pointage.statut', 'retard');
    }

    public function test_refuse_double_pointage_pour_le_meme_cours(): void
    {
        $ctx = $this->makeEnseignant(1, '08:00');
        Sanctum::actingAs($ctx['user']);

        $this->travelTo('2025-09-01 07:50:00');

        $this->postJson('/api/pointages', ['emploi_du_temps_id' => $ctx['edt']->id, 'code' => $ctx['code']])->assertOk();
        $this->postJson('/api/pointages', ['emploi_du_temps_id' => $ctx['edt']->id, 'code' => $ctx['code']])->assertStatus(422);
    }

    public function test_geoloc_hors_rayon_refuse(): void
    {
        config(['pointage.mode_test' => false]);

        Etablissement::create([
            'nom' => 'Lycée Test',
            'plan' => 'vip', // Le pointage des enseignants est réservé à la formule VIP et plus.
            'latitude' => 12.1064,
            'longitude' => 15.0445,
            'rayon_pointage' => 150,
        ]);

        $ctx = $this->makeEnseignant(1, '08:00');
        Sanctum::actingAs($ctx['user']);

        $this->travelTo('2025-09-01 07:50:00');

        $this->postJson('/api/pointages', [
            'emploi_du_temps_id' => $ctx['edt']->id,
            'code' => $ctx['code'],
            'latitude' => 13.0,
            'longitude' => 16.0,
        ])->assertStatus(422);
    }

    public function test_aujourdhui_liste_les_cours_du_jour(): void
    {
        $ctx = $this->makeEnseignant(1, '08:00');
        Sanctum::actingAs($ctx['user']);

        $this->travelTo('2025-09-01 07:50:00');

        $this->getJson('/api/pointages/aujourdhui')
            ->assertOk()
            ->assertJsonCount(1, 'cours')
            ->assertJsonPath('cours.0.debut.pointable', true)
            ->assertJsonPath('cours.0.emploi_du_temps_id', $ctx['edt']->id);
    }

    public function test_refuse_pointage_avec_un_mauvais_code(): void
    {
        $ctx = $this->makeEnseignant(1, '08:00');
        Sanctum::actingAs($ctx['user']);

        $this->travelTo('2025-09-01 07:50:00');

        $this->postJson('/api/pointages', ['emploi_du_temps_id' => $ctx['edt']->id, 'code' => 'P-FAUX00'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Code de pointage incorrect.');
        $this->assertDatabaseCount('pointages', 0);
    }

    public function test_le_pointage_exige_le_code_et_accepte_la_casse_et_les_espaces(): void
    {
        $ctx = $this->makeEnseignant(1, '08:00');
        Sanctum::actingAs($ctx['user']);

        $this->travelTo('2025-09-01 07:50:00');

        $this->postJson('/api/pointages', ['emploi_du_temps_id' => $ctx['edt']->id])->assertStatus(422);

        $this->postJson('/api/pointages', [
            'emploi_du_temps_id' => $ctx['edt']->id,
            'code' => '  ' . strtolower($ctx['code']) . ' ',
        ])->assertOk();
    }

    public function test_le_pointage_de_fin_suit_l_heure_de_fin_du_cours(): void
    {
        $ctx = $this->makeEnseignant(1, '08:00');
        Sanctum::actingAs($ctx['user']);

        // Le cours finit à 09:00 : la fin est pointable de 08:45 à 09:15, pas avant.
        $this->travelTo('2025-09-01 08:30:00');
        $this->postJson('/api/pointages', ['emploi_du_temps_id' => $ctx['edt']->id, 'code' => $ctx['code'], 'type' => 'fin'])
            ->assertStatus(422);

        $this->travelTo('2025-09-01 07:50:00');
        $this->postJson('/api/pointages', ['emploi_du_temps_id' => $ctx['edt']->id, 'code' => $ctx['code']])->assertOk();

        $this->travelTo('2025-09-01 09:05:00');
        $this->postJson('/api/pointages', ['emploi_du_temps_id' => $ctx['edt']->id, 'code' => $ctx['code'], 'type' => 'fin'])
            ->assertOk()
            ->assertJsonPath('pointage.type', 'fin')
            ->assertJsonPath('pointage.statut', 'retard');
    }

    public function test_le_debut_et_la_fin_d_un_cours_sont_pointables_separement(): void
    {
        $ctx = $this->makeEnseignant(1, '08:00');
        Sanctum::actingAs($ctx['user']);

        $this->travelTo('2025-09-01 07:50:00');
        $this->postJson('/api/pointages', ['emploi_du_temps_id' => $ctx['edt']->id, 'code' => $ctx['code']])->assertOk();
        $this->postJson('/api/pointages', ['emploi_du_temps_id' => $ctx['edt']->id, 'code' => $ctx['code']])->assertStatus(422);

        $this->travelTo('2025-09-01 08:55:00');
        $this->postJson('/api/pointages', ['emploi_du_temps_id' => $ctx['edt']->id, 'code' => $ctx['code'], 'type' => 'fin'])->assertOk();
        $this->postJson('/api/pointages', ['emploi_du_temps_id' => $ctx['edt']->id, 'code' => $ctx['code'], 'type' => 'fin'])->assertStatus(422);
    }

    public function test_un_second_cours_avec_une_autre_classe_est_liste_et_pointable_a_son_heure(): void
    {
        $ctx = $this->makeEnseignant(1, '08:00');
        Sanctum::actingAs($ctx['user']);

        $classe2 = Classe::factory()->create();
        $creneau2 = Creneau::create(['heure_debut' => '10:00', 'heure_fin' => '11:00', 'ordre' => 2]);
        EmploiDuTemps::create([
            'classe_id' => $classe2->id,
            'matiere_id' => Matiere::factory()->create()->id,
            'enseignant_id' => $ctx['user']->enseignant_id,
            'jour' => 1,
            'creneau_id' => $creneau2->id,
        ]);

        $this->travelTo('2025-09-01 10:05:00');
        $reponse = $this->getJson('/api/pointages/aujourdhui')->assertOk()->assertJsonCount(2, 'cours');
        $this->assertSame('10:00', $reponse->json('cours.1.heure_debut'));
        $this->assertSame('11:00', $reponse->json('cours.1.heure_fin'));
        $this->assertSame('ouvert', $reponse->json('cours.1.debut.etat'));
    }

    public function test_la_fin_exige_que_le_debut_soit_pointe(): void
    {
        $ctx = $this->makeEnseignant(1, '08:00');
        Sanctum::actingAs($ctx['user']);

        $this->travelTo('2025-09-01 08:55:00');
        $this->postJson('/api/pointages', ['emploi_du_temps_id' => $ctx['edt']->id, 'code' => $ctx['code'], 'type' => 'fin'])
            ->assertStatus(422)
            ->assertJsonPath('message', "Pointez d'abord le début de ce cours.");

        $this->assertDatabaseCount('pointages', 0);
    }

    public function test_la_liste_bloque_la_fin_tant_que_le_debut_n_est_pas_pointe(): void
    {
        $ctx = $this->makeEnseignant(1, '08:00');
        Sanctum::actingAs($ctx['user']);

        $this->travelTo('2025-09-01 08:55:00');
        $this->getJson('/api/pointages/aujourdhui')
            ->assertOk()
            ->assertJsonPath('cours.0.fin.etat', 'bloque')
            ->assertJsonPath('cours.0.fin.pointable', false);
    }
}
