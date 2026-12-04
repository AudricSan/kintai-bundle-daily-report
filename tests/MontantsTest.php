<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport\Tests;

use Kintai\Bundles\DailyReport\Montants;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase as BaseTestCase;

/** Montants saisis en texte décimal, convertis en centimes entiers sans passer par un flottant. */
final class MontantsTest extends BaseTestCase
{
    /** @return array<string, array{string, int}> */
    public static function valides(): array
    {
        return [
            'entier' => ['1234', 123400],
            'point' => ['1234.5', 123450],
            'virgule' => ['12,34', 1234],
            'espaces de milliers' => ['1 234,56', 123456],
            'espace insécable' => ["1\u{00A0}234.05", 123405],
            'zéro' => ['0', 0],
            'vide = zéro' => ['', 0],
            'piège flottant' => ['0.29', 29],
            'grand' => ['9999999999.99', 999999999999],
        ];
    }

    #[DataProvider('valides')]
    public function test_conversion_en_centimes(string $saisie, int $centimes): void
    {
        $this->assertSame($centimes, Montants::enCentimes($saisie));
    }

    /** @return array<string, array{string}> */
    public static function invalides(): array
    {
        return ['lettres' => ['abc'], 'négatif' => ['-5'], 'trois décimales' => ['1.234'], 'deux séparateurs' => ['1.2.3'], 'trop grand' => ['10000000000'], 'exposant' => ['1e3']];
    }

    #[DataProvider('invalides')]
    public function test_saisie_invalide_renvoie_null(string $saisie): void
    {
        $this->assertNull(Montants::enCentimes($saisie));
    }

    public function test_formatage_pour_un_champ_de_saisie(): void
    {
        $this->assertSame('1234.56', Montants::saisie(123456));
        $this->assertSame('0.05', Montants::saisie(5));
        $this->assertSame('0.00', Montants::saisie(0));
    }
}
