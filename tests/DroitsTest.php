<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport\Tests;

use Kintai\Bundles\DailyReport\Droits;

/** Périmètre des permissions : rôle global (toute l'organisation) ou limité à un magasin, jamais celui d'un autre. */
final class DroitsTest extends TestCase
{
    public function test_un_role_global_vaut_pour_tous_les_magasins(): void
    {
        $this->donner(1, 'daily_report.approve', null);

        $this->assertTrue(Droits::peut(1, 'daily_report.approve', 1));
        $this->assertTrue(Droits::peut(1, 'daily_report.approve', 2));
    }

    public function test_un_role_de_magasin_ne_vaut_que_pour_ce_magasin(): void
    {
        $this->donner(1, 'daily_report.approve', 1);

        $this->assertTrue(Droits::peut(1, 'daily_report.approve', 1));
        $this->assertFalse(Droits::peut(1, 'daily_report.approve', 2));
        $this->assertSame([1], Droits::magasins(1, 'daily_report.approve'));
    }

    public function test_une_autre_cle_ou_un_autre_utilisateur_ne_donne_rien(): void
    {
        $this->donner(1, 'daily_report.view', null);

        $this->assertFalse(Droits::peut(1, 'daily_report.approve', 1));
        $this->assertFalse(Droits::peut(2, 'daily_report.view', 1));
    }

    public function test_detenteurs_d_un_magasin_comprend_les_globaux_et_exclut_les_autres_magasins(): void
    {
        $this->donner(1, 'daily_report.approve', 1);
        $this->donner(2, 'daily_report.approve', null);
        $this->donner(3, 'daily_report.approve', 2);
        $this->donner(4, 'daily_report.view', 1);

        $this->assertSame([1, 2], Droits::detenteurs('daily_report.approve', 1));
        $this->assertSame([2, 3], Droits::detenteurs('daily_report.approve', 2));
    }
}
