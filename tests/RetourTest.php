<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport\Tests;

use Kintai\Bundles\DailyReport\Retour;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase as BaseTestCase;

/** Retour vers la liste d'origine : seule une adresse interne au bundle est acceptée (aucune redirection ouverte). */
final class RetourTest extends BaseTestCase
{
    public function test_une_liste_filtree_est_conservee(): void
    {
        $url = '/extensions/daily-report?store_id=2&status=submitted&from=2026-12-01';

        $this->assertSame($url, Retour::assainir($url, '/extensions/daily-report'));
    }

    /** @return array<string, array{mixed}> */
    public static function refuses(): array
    {
        return [
            'hôte externe' => ['https://evil.example/extensions/daily-report'],
            'protocole relatif' => ['//evil.example'],
            'autre chemin interne' => ['/admin'],
            'préfixe trompeur' => ['/extensions/daily-reportage'],
            'double barre' => ['/extensions/daily-report//evil'],
            'antislash' => ['/extensions/daily-report\evil'],
            'retour à la ligne' => ["/extensions/daily-report\r\nSet-Cookie: x=1"],
            'tableau' => [['/extensions/daily-report']],
            'null' => [null],
            'vide' => [''],
        ];
    }

    #[DataProvider('refuses')]
    public function test_une_adresse_douteuse_donne_le_repli(mixed $valeur): void
    {
        $this->assertSame('/extensions/daily-report', Retour::assainir($valeur, '/extensions/daily-report'));
    }
}
