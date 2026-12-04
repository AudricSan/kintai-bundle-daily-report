<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport;

/**
 * Montants saisis en texte (« 1 234,56 ») convertis en centimes entiers, sans jamais passer par un flottant : aucune
 * erreur d'arrondi, et la saisie reste exacte. Deux décimales au plus, jamais négatif, 10 chiffres avant la virgule au plus.
 */
final class Montants
{
    /** @return int|null centimes, ou null si la saisie n'est pas un montant valide (vide = zéro) */
    public static function enCentimes(string $saisie): ?int
    {
        $net = preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $saisie);

        if ($net === null || $net === '') {
            return $net === '' ? 0 : null;
        }

        if (preg_match('/^(\d{1,10})(?:[.,](\d{1,2}))?$/', $net, $m) !== 1) {
            return null;
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    /** Valeur d'un champ de saisie (point décimal, deux décimales). */
    public static function saisie(int $centimes): string
    {
        return intdiv($centimes, 100).'.'.str_pad((string) ($centimes % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Affichage lisible (séparateur de milliers, virgule décimale), sans devise : le noyau ne la porte pas. */
    public static function affichage(int $centimes): string
    {
        return number_format($centimes / 100, 2, ',', ' ');
    }
}
