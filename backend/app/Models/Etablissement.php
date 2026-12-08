<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Etablissement extends Model
{
    use HasFactory;

    protected $appends = ['pays_info'];

    protected $fillable = [
        'nom',
        'pays',
        'devise',
        'ministere',
        'adresse',
        'telephone',
        'email',
        'ville',
        'responsable',
        'annee_scolaire',
        'prefixe_matricule',
        'bulletin_signature_nom',
        'bulletin_signature_titre',
        'bulletin_mention',
        'bulletin_afficher_rang',
        'bulletin_couleur',
        'recu_prefixe',
        'recu_afficher_logo',
        'recu_signature_path',
        'recu_rib',
        'recu_mentions',
        'frais_inscription_niveaux',
        'logo_path',
        'couleur_principale',
        'latitude',
        'longitude',
        'rayon_pointage',
    ];

    protected $casts = [
        'latitude' => 'float',
        'bulletin_afficher_rang' => 'boolean',
        'recu_afficher_logo' => 'boolean',
        'frais_inscription_niveaux' => 'array',
        'longitude' => 'float',
        'rayon_pointage' => 'integer',
    ];

    // ── Relations ──────────────────────────────────────

    public function classes(): HasMany
    {
        return $this->hasMany(Classe::class)->withoutGlobalScopes();
    }

    public function etudiants(): HasMany
    {
        return $this->hasMany(Etudiant::class)->withoutGlobalScopes();
    }

    public function enseignants(): HasMany
    {
        return $this->hasMany(Enseignant::class)->withoutGlobalScopes();
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class)->withoutGlobalScopes();
    }

    // ── Helpers ────────────────────────────────────────

    /** Code pays reconnu (catalogue config/pays.php), sinon le pays par défaut. */
    public function paysCode(): string
    {
        return array_key_exists((string) $this->pays, config('pays.liste', []))
            ? (string) $this->pays
            : config('pays.defaut');
    }

    /** En-tête officiel, devise nationale, monnaie et indicatif du pays de l'école. */
    public function getPaysInfoAttribute(): array
    {
        return ['code' => $this->paysCode()] + config('pays.liste.'.$this->paysCode(), []);
    }

    /** Symbole de la monnaie de l'école (FCFA, GNF, DH…), pour les montants des élèves et des dépenses. */
    public function monnaie(): string
    {
        return $this->pays_info['monnaie'] ?? 'FCFA';
    }
}
