<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport\Tests;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Les migrations créent les tables du bundle, préfixées par le slug, avec un seul rapport par magasin et par jour. */
final class MigrationTest extends TestCase
{
    public function test_les_tables_ont_les_colonnes_attendues(): void
    {
        $this->assertEqualsCanonicalizing(
            ['id', 'store_id', 'author_id', 'report_date', 'sales_cents', 'customer_count', 'labor_cost_cents', 'waste_cents', 'notes', 'status',
                'submitted_at', 'validated_by', 'validated_at', 'return_reason', 'returned_by', 'returned_at', 'created_at', 'updated_at'],
            Schema::getColumnListing('daily_report_rapports'),
        );
        $this->assertEqualsCanonicalizing(['store_id', 'actif', 'heure_validation_auto'], Schema::getColumnListing('daily_report_reglages'));
    }

    public function test_les_fichiers_de_migration_sont_prefixes_par_le_slug(): void
    {
        $fichiers = glob(__DIR__.'/../database/migrations/*.php') ?: [];
        $this->assertNotEmpty($fichiers);

        foreach ($fichiers as $fichier) {
            $this->assertMatchesRegularExpression('/^\d{4}_\d{2}_\d{2}_\d{6}_daily_report_/', basename($fichier));
        }
    }

    public function test_un_seul_rapport_par_magasin_et_par_jour(): void
    {
        $this->rapport(['store_id' => 1, 'report_date' => '2026-12-04']);
        $this->rapport(['store_id' => 2, 'report_date' => '2026-12-04']);

        $this->expectException(QueryException::class);
        $this->rapport(['store_id' => 1, 'report_date' => '2026-12-04']);
    }

    public function test_valeurs_par_defaut(): void
    {
        $id = DB::table('daily_report_rapports')->insertGetId(['store_id' => 1, 'author_id' => 1, 'report_date' => '2026-12-04']);
        $ligne = DB::table('daily_report_rapports')->where('id', $id)->first();

        $this->assertSame('draft', $ligne->status);
        $this->assertSame(0, (int) $ligne->sales_cents);

        DB::table('daily_report_reglages')->insert(['store_id' => 1]);
        $this->assertSame(1, (int) DB::table('daily_report_reglages')->where('store_id', 1)->value('actif'));
    }

    public function test_le_retour_arriere_supprime_les_tables(): void
    {
        (require __DIR__.'/../database/migrations/2026_12_05_000400_daily_report_create_tables.php')->down();

        $this->assertFalse(Schema::hasTable('daily_report_rapports'));
        $this->assertFalse(Schema::hasTable('daily_report_reglages'));
    }
}
