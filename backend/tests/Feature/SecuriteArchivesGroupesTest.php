    public function test_assistant_ne_donne_pas_les_statistiques_aux_gestionnaires(): void
    {
        $etab = $this->etablissement('vip');
        Sanctum::actingAs(User::factory()->create(['role' => 'gestionnaire', 'etablissement_id' => $etab->id]));

        $reponse = $this->postJson('/api/assistant', ['message' => 'statistiques des élèves'])->assertOk()->json('reply');
        $this->assertStringContainsString("n'est pas accessible", $reponse);
    }

    public function test_calendrier_lisible_par_tous_et_saisi_par_la_direction(): void
    {
        $etab = $this->etablissement('standard');
        Sanctum::actingAs(User::factory()->create(['role' => 'secretaire', 'etablissement_id' => $etab->id]));
        $this->getJson('/api/calendrier')->assertOk();
        $this->postJson('/api/calendrier', ['titre' => 'Rentrée', 'type' => 'rentree', 'date_debut' => '2026-10-01'])->assertForbidden();

        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'etablissement_id' => $etab->id]));
        $this->postJson('/api/calendrier', ['titre' => 'Rentrée', 'type' => 'rentree', 'date_debut' => '2026-10-01', 'date_fin' => '2026-10-02'])
            ->assertCreated();
        $this->getJson('/api/calendrier')->assertOk()->assertJsonCount(1);
    }
}
