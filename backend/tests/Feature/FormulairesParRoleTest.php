<?php

namespace Tests\Feature;

use App\Models\Etablissement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Régression : les pages affichées à un rôle doivent correspondre aux écritures que le serveur accepte.
 * Un rôle refusé par le serveur (403) ne doit pas voir le formulaire correspondant.
 */
class FormulairesParRoleTest extends TestCase
{
    use RefreshDatabase;

    private Etablissement $ecole;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ecole = Etablissement::factory()->create();
    }

    private function connecter(string $role): void
    {
        $user = User::factory()->create([
            'role' => $role,
            'etablissement_id' => $this->ecole->id,
        ]);
        Sanctum::actingAs($user);
    }

    public function test_faire_l_appel_est_refuse_au_secretaire_et_au_proviseur(): void
    {
        foreach (['secretaire', 'proviseur'] as $role) {
            $this->connecter($role);
            $this->postJson('/api/appels', [])->assertForbidden();
        }
    }

    public function test_faire_l_appel_est_accepte_aux_roles_de_la_vie_scolaire(): void
    {
        foreach (['enseignant', 'admin', 'censeur', 'cpe', 'surveillant'] as $role) {
            $this->connecter($role);
            // Corps vide : la validation répond 422, ce qui prouve que le rôle est autorisé.
            $this->postJson('/api/appels', [])->assertUnprocessable();
        }
    }

    public function test_les_enseignants_sont_geres_par_admin_et_proviseur_seulement(): void
    {
        $this->connecter('censeur');
        $this->postJson('/api/enseignants', [])->assertForbidden();

        $this->connecter('proviseur');
        $this->postJson('/api/enseignants', [])->assertUnprocessable();
    }

    public function test_la_creation_d_eleve_est_ouverte_au_secretaire_mais_pas_au_cpe(): void
    {
        $this->connecter('cpe');
        $this->postJson('/api/etudiants', [])->assertForbidden();

        $this->connecter('secretaire');
        $this->postJson('/api/etudiants', [])->assertUnprocessable();
    }
}
