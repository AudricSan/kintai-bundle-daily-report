<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport\Tests;

use Kintai\Bundles\DailyReport\DailyReportBundle;
use Kintai\Contract\Bundle;
use Kintai\Contract\Cron\TacheCron;
use Kintai\Contract\Manifest;
use Kintai\Contract\Ventes\FournisseurVentes;
use PHPUnit\Framework\TestCase as BaseTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** Le bundle respecte le contrat : manifeste valide, rien de l'application importé, langues alignées, déclarations conformes. */
final class BundleTest extends BaseTestCase
{
    private const RACINE = __DIR__.'/..';

    public function test_le_manifeste_est_valide_et_compatible(): void
    {
        $manifest = Manifest::fromFile(self::RACINE.'/bundle.json');

        $this->assertSame('daily-report', $manifest->slug);
        $this->assertSame('officiel', $manifest->confiance);
        $this->assertSame('0.1.0', $manifest->version);
        $this->assertSame(1, $manifest->contrat);
        $this->assertSame(6, $manifest->contratRevision, 'le bundle s’appuie sur la révision 6 (refus délégué, notifications, écriture de shifts, droits par magasin)');
        $this->assertSame(DailyReportBundle::class, $manifest->classe);
        $this->assertNull($manifest->compatibleAvec('0.0.1'));
    }

    public function test_le_bundle_ne_depend_que_du_contrat_et_de_la_bibliotheque_illuminate(): void
    {
        $fichiers = [self::RACINE.'/routes.php', ...glob(self::RACINE.'/database/migrations/*.php') ?: [], ...glob(self::RACINE.'/resources/views/*.blade.php') ?: []];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::RACINE.'/src')) as $fichier) {
            if ($fichier->isFile() && $fichier->getExtension() === 'php') {
                $fichiers[] = $fichier->getPathname();
            }
        }

        foreach ($fichiers as $fichier) {
            $contenu = (string) file_get_contents($fichier);
            $this->assertDoesNotMatchRegularExpression('/^use App\\\\/m', $contenu, $fichier);
            $this->assertStringNotContainsString('App\\', str_replace('Kintai\\Bundles\\DailyReport\\', '', $contenu), $fichier);
            $this->assertDoesNotMatchRegularExpression('/style\s*=|onclick\s*=/i', $contenu, $fichier);
        }
    }

    public function test_les_declarations_sont_conformes(): void
    {
        $bundle = new DailyReportBundle;

        $this->assertSame(['daily_report' => ['view', 'create', 'update', 'submit', 'approve', 'delete']], $bundle->permissions());

        $cles = array_map(fn (string $action): string => 'daily_report.'.$action, $bundle->permissions()['daily_report']);
        $this->assertContains($bundle->navigation()[0]->permission, $cles);

        $this->assertCount(1, $bundle->fournisseursVentes());
        $this->assertInstanceOf(FournisseurVentes::class, $bundle->fournisseursVentes()[0]);

        $taches = $bundle->tachesCron();
        $this->assertCount(1, $taches);
        $this->assertInstanceOf(TacheCron::class, $taches[0]);
        $this->assertSame('auto-validate', $taches[0]->cle());
        $this->assertMatchesRegularExpression('/^[a-z0-9_-]+$/', $taches[0]->cle());
        $this->assertSame('0 * * * *', $taches[0]->frequence());

        $types = $bundle->typesNotification();
        $this->assertSame(['soumission', 'decision'], array_map(fn ($t) => $t->cle(), $types));

        foreach ($types as $type) {
            $this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]*$/', $type->cle());
            $this->assertArrayHasKey($type->libelle(), $this->langue('fr'));
        }

        // Cycle propre au bundle : aucun type de demande du moteur, ni autre déclaration.
        $this->assertSame([], $bundle->typesDeDemande());
        $this->assertSame([], $bundle->fournisseursAbsences());
        $this->assertSame([], $bundle->fournisseursPointages());
        $this->assertSame([], $bundle->sectionsProfil());
        $this->assertSame([], $bundle->fonctionsMagasin());
        $this->assertSame([], $bundle->widgets());
        $this->assertSame([], $bundle->ecouteurs());
        $this->assertSame([], $bundle->evenementsWebhook());
        $this->assertNull($bundle->routesApi());
        $this->assertInstanceOf(Bundle::class, $bundle);
    }

    public function test_les_scripts_en_ligne_des_vues_portent_un_nonce(): void
    {
        $vues = glob(self::RACINE.'/resources/views/*.blade.php') ?: [];
        $this->assertCount(4, $vues);

        foreach ($vues as $vue) {
            preg_match_all('/<script[^>]*>/i', (string) file_get_contents($vue), $balises);

            foreach ($balises[0] as $balise) {
                $this->assertStringContainsString('nonce="{{ csp_nonce() }}"', $balise, basename($vue));
            }
        }
    }

    public function test_les_trois_langues_ont_les_memes_cles_et_les_memes_parametres(): void
    {
        $fr = $this->langue('fr');

        foreach (['en', 'ja'] as $code) {
            $autre = $this->langue($code);
            $this->assertSame(array_keys($fr), array_keys($autre), "clés de {$code}");

            foreach ($fr as $cle => $texte) {
                preg_match_all('/:[a-z]+/', $texte, $attendus);
                preg_match_all('/:[a-z]+/', $autre[$cle], $obtenus);
                $this->assertEqualsCanonicalizing(array_unique($attendus[0]), array_unique($obtenus[0]), "paramètres de {$cle} en {$code}");
                $this->assertNotSame('', trim($autre[$cle]), "{$cle} vide en {$code}");
            }
        }
    }

    public function test_toute_cle_utilisee_existe(): void
    {
        $fr = $this->langue('fr');
        $sources = [...glob(self::RACINE.'/src/*.php') ?: [], ...glob(self::RACINE.'/src/Http/*.php') ?: [], ...glob(self::RACINE.'/resources/views/*.blade.php') ?: []];

        foreach ($sources as $source) {
            preg_match_all("/'(daily_report\\.[a-z_]+|permissions\\.category\\.daily_report)'/", (string) file_get_contents($source), $trouvees);

            foreach ($trouvees[1] as $cle) {
                // Préfixe d'une clé composée (`daily_report.status_` + statut) : vérifiée plus bas.
                if (str_ends_with($cle, '_')) {
                    continue;
                }

                // Les permissions (daily_report.request...) ne sont pas des clés de langue.
                if (in_array($cle, ['daily_report.view', 'daily_report.create', 'daily_report.update', 'daily_report.submit', 'daily_report.approve', 'daily_report.delete'], true)) {
                    continue;
                }

                $this->assertArrayHasKey($cle, $fr, "{$cle} utilisée dans ".basename($source));
            }
        }

        $this->assertArrayHasKey('permissions.category.daily_report', $fr);

        foreach (['draft', 'submitted', 'validated'] as $statut) {
            $this->assertArrayHasKey('daily_report.status_'.$statut, $fr);
        }
    }

    /** @return array<string, string> */
    private function langue(string $code): array
    {
        /** @var array<string, string> $textes */
        $textes = json_decode((string) file_get_contents(self::RACINE."/lang/{$code}.json"), true, flags: JSON_THROW_ON_ERROR);

        return $textes;
    }
}
