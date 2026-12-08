<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Numérotation des reçus, propre à chaque école : PRÉFIXE-AAAA-0001, repart de 1 chaque année.
 * Le compteur est verrouillé pendant l'attribution : deux encaissements simultanés n'obtiennent jamais le même numéro.
 */
class NumeroRecu
{
    public const PREFIXE_DEFAUT = 'REC';

    /**
     * Attribue le prochain numéro pour l'année donnée (ex. « 2026-2027 » → 2026).
     * $serie sépare les séries d'une même école (ex. « ABO » pour les reçus d'abonnement).
     */
    public static function attribuer(?int $etablissementId, ?string $prefixe, ?string $annee, ?string $serie = null): string
    {
        $annee = preg_match('/^(\d{4})/', (string) $annee, $m) ? $m[1] : date('Y');
        $prefixe = self::prefixeNettoye($prefixe);
        $cle = $serie ? $serie.'-'.$annee : $annee;
        $etab = $etablissementId ?? 0;

        $numero = DB::transaction(function () use ($etab, $cle) {
            DB::table('compteurs_recus')->insertOrIgnore([
                'etablissement_id' => $etab,
                'cle' => $cle,
                'dernier' => 0,
            ]);

            $ligne = DB::table('compteurs_recus')
                ->where('etablissement_id', $etab)
                ->where('cle', $cle)
                ->lockForUpdate()
                ->first();

            $suivant = $ligne->dernier + 1;
            DB::table('compteurs_recus')
                ->where('etablissement_id', $etab)
                ->where('cle', $cle)
                ->update(['dernier' => $suivant]);

            return $suivant;
        });

        return $prefixe.'-'.$annee.'-'.str_pad((string) $numero, 4, '0', STR_PAD_LEFT);
    }

    /** Préfixe court et lisible : lettres et chiffres en majuscules, 12 caractères au plus. */
    public static function prefixeNettoye(?string $prefixe): string
    {
        $propre = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $prefixe));

        return $propre !== '' ? substr($propre, 0, 12) : self::PREFIXE_DEFAUT;
    }
}
