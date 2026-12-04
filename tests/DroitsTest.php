<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport\Tests;

use Kintai\Contract\Droits\DetenteursMagasin;
use Kintai\Contract\Droits\DroitsMagasin;

/**
 * Le bundle lit ses droits dans le service `DroitsMagasin` du contrat (faux ici, même sémantique que le noyau) : rôle
 * global (toute l'organisation) ou limité à un magasin, jamais celui d'un autre. Les détenteurs d'une clé (notification des
 * approbateurs) viennent du contrat `DetenteursMagasin`.
 */
final class DroitsTest extends TestCase
{
    public function test_un_role_global_vaut_pour_tous_les_magasins(): void
    {
        $this->donner(1, 'daily_report.approve', null);

        $this->assertNull(app(DroitsMagasin::class)->magasinsPour(1, 'daily_report.approve'));
        $this->assertTrue(app(DroitsMagasin::class)->peut(1, 'daily_report.approve', 1));
        $this->assertTrue(app(DroitsMagasin::class)->peut(1, 'daily_report.approve', 2));
    }

    public function test_un_role_de_magasin_ne_vaut_que_pour_ce_magasin(): void
    {
        $this->donner(1, 'daily_report.approve', 1);

        $this->assertTrue(app(DroitsMagasin::class)->peut(1, 'daily_report.approve', 1));
        $this->assertFalse(app(DroitsMagasin::class)->peut(1, 'daily_report.approve', 2));
        $this->assertSame([1], app(DroitsMagasin::class)->magasinsPour(1, 'daily_report.approve'));
    }

    public function test_une_autre_cle_ou_un_autre_utilisateur_ne_donne_rien(): void
    {
        $this->donner(1, 'daily_report.view', null);

        $this->assertFalse(app(DroitsMagasin::class)->peut(1, 'daily_report.approve', 1));
        $this->assertFalse(app(DroitsMagasin::class)->peut(2, 'daily_report.view', 1));
        $this->assertSame([], app(DroitsMagasin::class)->magasinsPour(2, 'daily_report.view'));
    }

    public function test_detenteurs_d_un_magasin_comprend_les_globaux_et_exclut_les_autres_magasins(): void
    {
        $this->donner(1, 'daily_report.approve', 1);
        $this->donner(2, 'daily_report.approve', null);
        $this->donner(3, 'daily_report.approve', 2);
        $this->donner(4, 'daily_report.view', 1);

        $this->assertSame([1, 2], app(DetenteursMagasin::class)->detenteurs('daily_report.approve', 1));
        $this->assertSame([2, 3], app(DetenteursMagasin::class)->detenteurs('daily_report.approve', 2));
    }
}
