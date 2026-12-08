<?php

namespace Tests\Feature;

use App\Models\Etablissement;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SuperAdminAnnoncesTest extends TestCase
{
    use RefreshDatabase;

    public function test_seul_le_super_admin_peut_annoncer(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'etablissement_id' => 1]));
        $this->postJson('/api/super-admin/annonces', ['titre' => 'x', 'contenu' => 'y', 'cible' => 'tous'])->assertForbidden();
    }
}
