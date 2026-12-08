<?php

namespace Tests\Feature;

use App\Models\Etablissement;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Permissions personnalisées (VIP et plus) et dépenses de l'établissement (Entreprise). */
class DepensesEtPermissionsFormuleTest extends TestCase
{
    use RefreshDatabase;

    private function etablissement(string $plan): Etablissement
    {
        return Etablissement::create(['nom' => "Lycée {$plan}", 'plan' => $plan, 'statut_abonnement' => 'actif']);
    }

    public function test_vip_peut_accorder_des_permissions(): void
    {
        $etab = $this->etablissement('vip');
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'etablissement_id' => $etab->id]));

        $cree = $this->postJson('/api/users', [
            'name' => 'Censeur', 'email' => 'cen@test.com', 'role' => 'censeur', 'password' => 'secret123',
            'permissions' => ['notes.modifier'],
        ])->assertCreated()->json('user');

        $this->assertTrue(User::find($cree['id'])->hasPermission('notes.modifier'));
        $this->assertSame(1, Permission::where('code', 'notes.modifier')->count());
    }
}
