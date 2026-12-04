<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport;

/**
 * Retour vers la liste d'origine : depuis un rapport, le bouton retour ramène à la liste d'où l'on vient, filtres conservés.
 * L'adresse circule dans l'URL (`?retour=`) et dans un champ caché des formulaires ; elle n'est jamais crue sur parole :
 * seule une adresse interne au bundle est acceptée, sinon on retombe sur la liste. Aucune redirection ouverte.
 */
final class Retour
{
    /** @param string $base adresse de la liste (sans filtre), aussi valeur de repli */
    public static function assainir(mixed $valeur, string $base): string
    {
        if (! is_string($valeur) || ! str_starts_with($valeur, $base)) {
            return $base;
        }

        $suite = substr($valeur, strlen($base));

        // Après la base : rien, une requête, ou un sous-chemin (pas un autre mot : /daily-reportage).
        if ($suite !== '' && $suite[0] !== '?' && $suite[0] !== '/') {
            return $base;
        }

        if (str_contains($valeur, '//') || str_contains($valeur, '\\') || preg_match('/[\x00-\x20\x7f]/', $valeur) === 1) {
            return $base;
        }

        return $valeur;
    }
}
