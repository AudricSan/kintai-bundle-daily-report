<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport\Tests;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Kintai\Bundles\DailyReport\Reglages;

/** Réglages par magasin : lecture par défaut, enregistrement par le détenteur de `update`, heure validée. */
final class ReglagesTest extends TestCase
{
    public function test_valeurs_par_defaut_sans_ligne(): void
    {
        $this->assertSame(['actif' => true, 'heure_validation_auto' => null], Reglages::pour(1));
    }

    public function test_enregistrement_par_un_gerant_du_magasin(): void
    {
        $this->donner(1, 'daily_report.update', 1);

        Reglages::enregistrer(1, 1, ['actif' => true, 'heure_validation_auto' => '03:30']);
        $this->assertSame(['actif' => true, 'heure_validation_auto' => '03:30'], Reglages::pour(1));

        Reglages::enregistrer(1, 1, ['actif' => false, 'heure_validation_auto' => '']);
        $this->assertSame(['actif' => false, 'heure_validation_auto' => null], Reglages::pour(1));
    }

    public function test_refus_hors_du_magasin_et_heure_invalide(): void
    {
        $this->donner(1, 'daily_report.update', 1);

        try {
            Reglages::enregistrer(1, 2, ['actif' => true, 'heure_validation_auto' => '03:30']);
            $this->fail('droit par magasin attendu');
        } catch (AuthorizationException) {
        }

        $this->expectException(ValidationException::class);
        Reglages::enregistrer(1, 1, ['actif' => true, 'heure_validation_auto' => '25:99']);
    }
}
