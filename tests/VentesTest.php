<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Kintai\Bundles\DailyReport\FournisseurVentesRapports;
use Kintai\Contract\Ventes\FournisseurVentes;

/** Ventes fournies au noyau : seuls les rapports validés, du bon magasin et du bon jour local, en centimes. */
final class VentesTest extends TestCase
{
    private function jour(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, 'UTC');
    }

    public function test_implemente_le_contrat(): void
    {
        $this->assertInstanceOf(FournisseurVentes::class, new FournisseurVentesRapports);
    }

    public function test_un_rapport_valide_est_une_vente_en_centimes_au_debut_du_jour_local(): void
    {
        $this->fuseau(1, 'Asia/Tokyo');
        $this->rapport(['status' => 'validated', 'report_date' => '2026-12-04', 'sales_cents' => 123456]);

        $ventes = (new FournisseurVentesRapports)->ventesDu(1, $this->jour('2026-12-04'));

        $this->assertCount(1, $ventes);
        $this->assertSame(1, $ventes[0]->magasinId);
        $this->assertSame(123456, $ventes[0]->montantCentimes);
        $this->assertSame('2026-12-03 15:00:00', $ventes[0]->realiseeLe->utc()->format('Y-m-d H:i:s'), 'minuit à Tokyo');
        $this->assertSame('Asia/Tokyo', $ventes[0]->realiseeLe->getTimezone()->getName());
    }

    public function test_brouillon_et_soumis_ne_sont_pas_exposes_puis_le_sont_apres_validation(): void
    {
        $id = $this->rapport(['status' => 'draft', 'report_date' => '2026-12-04']);
        $fournisseur = new FournisseurVentesRapports;

        $brouillon = $fournisseur->ventesDu(1, $this->jour('2026-12-04'));
        $this->assertSame([], $brouillon);

        DB::table('daily_report_rapports')->where('id', $id)->update(['status' => 'submitted']);
        $soumis = $fournisseur->ventesDu(1, $this->jour('2026-12-04'));
        $this->assertSame([], $soumis);

        DB::table('daily_report_rapports')->where('id', $id)->update(['status' => 'validated']);
        $valide = $fournisseur->ventesDu(1, $this->jour('2026-12-04'));
        $this->assertCount(1, $valide);
    }

    public function test_autre_magasin_autre_jour_ou_magasin_inconnu_donnent_une_liste_vide(): void
    {
        $this->rapport(['status' => 'validated', 'store_id' => 2, 'report_date' => '2026-12-04']);
        $this->rapport(['status' => 'validated', 'store_id' => 1, 'report_date' => '2026-12-05']);
        $fournisseur = new FournisseurVentesRapports;

        $this->assertSame([], $fournisseur->ventesDu(1, $this->jour('2026-12-04')));
        $this->assertSame([], $fournisseur->ventesDu(99, $this->jour('2026-12-04')));
        $this->assertCount(1, $fournisseur->ventesDu(2, $this->jour('2026-12-04')));
    }
}
