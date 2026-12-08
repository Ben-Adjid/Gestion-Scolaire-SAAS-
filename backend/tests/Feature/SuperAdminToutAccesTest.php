<?php

namespace Tests\Feature;

use App\Models\Etablissement;
use App\Models\Etudiant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Plateforme à établissement unique : le super administrateur a les mêmes accès que l'administrateur
 * de l'école, plus les outils de la plateforme. Les anciennes routes multi-écoles n'existent plus.
 */
class SuperAdminToutAccesTest extends TestCase
{
    use RefreshDatabase;

    private Etablissement $ecole;
    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ecole = Etablissement::factory()->create(['nom' => 'Lycée Unique']);
        $this->superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'etablissement_id' => $this->ecole->id,
        ]);
        Sanctum::actingAs($this->superAdmin);
    }

    public function test_le_super_admin_lit_les_donnees_de_l_ecole(): void
    {
        Etudiant::factory()->count(2)->create(['etablissement_id' => $this->ecole->id]);

        $this->getJson('/api/etudiants')->assertOk();
        $this->getJson('/api/classes')->assertOk();
        $this->getJson('/api/absences')->assertOk();
        $this->getJson('/api/frais-scolaires')->assertOk();
        $this->getJson('/api/users')->assertOk();
    }

    public function test_le_super_admin_voit_l_identite_de_l_ecole_unique(): void
    {
        $this->getJson('/api/etablissement')
            ->assertOk()
            ->assertJsonPath('nom', 'Lycée Unique');
    }

    public function test_le_super_admin_modifie_l_ecole_depuis_les_parametres(): void
    {
        $this->postJson('/api/etablissement', [
            'nom' => 'Lycée Renommé',
            'pays' => $this->ecole->pays ?? 'SN',
            'annee_scolaire' => '2026-2027',
        ])->assertOk();

        $this->assertSame('Lycée Renommé', $this->ecole->fresh()->nom);
    }

    public function test_le_super_admin_saisit_une_note_comme_un_enseignant(): void
    {
        $classe = \App\Models\Classe::factory()->create(['etablissement_id' => $this->ecole->id]);
        $etudiant = Etudiant::factory()->create(['classe_id' => $classe->id, 'etablissement_id' => $this->ecole->id]);
        $matiere = \App\Models\Matiere::factory()->create(['etablissement_id' => $this->ecole->id]);

        $this->postJson('/api/notes', [
            'etudiant_id' => $etudiant->id,
            'matiere_id' => $matiere->id,
            'valeur' => 14,
            'trimestre' => 1,
        ])->assertCreated();
    }

    public function test_les_outils_de_plateforme_restent_accessibles(): void
    {
        $this->getJson('/api/super-admin/journal')->assertOk();
        $this->getJson('/api/super-admin/erreurs')->assertOk();
        $this->getJson('/api/super-admin/support')->assertOk();
    }

    public function test_les_anciennes_routes_multi_ecoles_ont_ete_retirees(): void
    {
        $this->getJson('/api/super-admin/etablissements')->assertNotFound();
        $this->postJson('/api/super-admin/etablissements', [])->assertNotFound();
        $this->getJson('/api/super-admin/groupes')->assertNotFound();
        $this->getJson('/api/groupe/synthese')->assertNotFound();
    }
}
