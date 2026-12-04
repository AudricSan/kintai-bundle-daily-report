<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Kintai\Bundles\DailyReport\Rapports;
use Kintai\Bundles\DailyReport\Reglages;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Règles du rapport journalier et protection par magasin. Acteurs : 1 Alice (gérante du magasin 1, tous les droits),
 * 2 Bob (employé du 1 : `create` seulement), 3 Carl (gérant du 2), 4 Dora (`view` et `approve` globaux), 5 Eve (aucun droit).
 */
final class RapportsTest extends TestCase
{
    private const TOUS = ['daily_report.view', 'daily_report.create', 'daily_report.update', 'daily_report.submit', 'daily_report.approve', 'daily_report.delete'];

    private CarbonImmutable $maintenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->maintenant = CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC');
        $this->donner(1, self::TOUS, 1);
        $this->donner(2, 'daily_report.create', 1);
        $this->donner(3, self::TOUS, 2);
        $this->donner(4, ['daily_report.view', 'daily_report.approve'], null);
    }

    /** @return array<string, mixed> */
    private function donnees(string $date = '2026-12-04'): array
    {
        return ['report_date' => $date, 'sales_total' => '1 234,50', 'customer_count' => '42', 'labor_cost' => '500', 'waste_total' => '12.5', 'notes' => 'RAS'];
    }

    private function statut(int $id): string
    {
        return (string) DB::table('daily_report_rapports')->where('id', $id)->value('status');
    }

    // --- création

    public function test_un_employe_avec_create_cree_son_brouillon_en_centimes(): void
    {
        $id = Rapports::creer(2, 1, $this->donnees(), $this->maintenant);

        $ligne = DB::table('daily_report_rapports')->where('id', $id)->first();
        $this->assertSame('draft', $ligne->status);
        $this->assertSame(2, (int) $ligne->author_id);
        $this->assertSame('2026-12-04', $ligne->report_date);
        $this->assertSame(123450, (int) $ligne->sales_cents);
        $this->assertSame(50000, (int) $ligne->labor_cost_cents);
        $this->assertSame(1250, (int) $ligne->waste_cents);
        $this->assertSame(42, (int) $ligne->customer_count);
    }

    public function test_creation_refusee_sans_droit_create_dans_ce_magasin(): void
    {
        $this->expectException(AuthorizationException::class);

        Rapports::creer(3, 1, $this->donnees(), $this->maintenant);
    }

    public function test_un_seul_rapport_par_magasin_et_par_jour_mais_un_autre_magasin_peut_avoir_le_sien(): void
    {
        Rapports::creer(1, 1, $this->donnees(), $this->maintenant);
        Rapports::creer(3, 2, $this->donnees(), $this->maintenant);

        $this->expectException(ValidationException::class);
        Rapports::creer(2, 1, $this->donnees(), $this->maintenant);
    }

    public function test_la_violation_d_unicite_d_une_insertion_concurrente_devient_une_erreur_de_validation(): void
    {
        $this->rapport(['store_id' => 1, 'report_date' => '2026-12-04']);

        try {
            Rapports::inserer(2, 1, '2026-12-04', ['sales_cents' => 0, 'customer_count' => 0, 'labor_cost_cents' => 0, 'waste_cents' => 0, 'notes' => null]);
            $this->fail('violation attendue');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('report_date', $e->errors());
        }
    }

    public function test_une_date_passee_est_refusee_sauf_avec_update_sur_le_magasin(): void
    {
        try {
            Rapports::creer(2, 1, $this->donnees('2026-12-03'), $this->maintenant);
            $this->fail('date passée attendue');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('report_date', $e->errors());
        }

        $id = Rapports::creer(1, 1, $this->donnees('2026-12-03'), $this->maintenant);
        $this->assertSame('draft', $this->statut($id));
    }

    public function test_le_jour_courant_se_calcule_dans_le_fuseau_du_magasin(): void
    {
        // 10 h UTC le 4 = 19 h le 4 à Tokyo, mais 2 h UTC le 4 = 11 h le 4 ; à 20 h UTC le 3 il est déjà le 4 à Tokyo.
        $this->fuseau(1, 'Asia/Tokyo');
        $tard = CarbonImmutable::parse('2026-12-03 20:00:00', 'UTC');

        $id = Rapports::creer(2, 1, $this->donnees('2026-12-04'), $tard);

        $this->assertSame('draft', $this->statut($id));
    }

    public function test_valeurs_invalides_refusees_avec_une_erreur_par_champ(): void
    {
        try {
            Rapports::creer(2, 1, ['report_date' => 'pas-une-date', 'sales_total' => 'abc', 'customer_count' => '-3', 'labor_cost' => '1.234', 'waste_total' => '', 'notes' => str_repeat('x', 2001)], $this->maintenant);
            $this->fail('validation attendue');
        } catch (ValidationException $e) {
            $this->assertEqualsCanonicalizing(['report_date', 'sales_total', 'customer_count', 'labor_cost', 'notes'], array_keys($e->errors()));
        }
    }

    public function test_un_magasin_desactive_refuse_la_creation(): void
    {
        Reglages::enregistrer(1, 1, ['actif' => false, 'heure_validation_auto' => '']);

        $this->expectException(ValidationException::class);
        Rapports::creer(2, 1, $this->donnees(), $this->maintenant);
    }

    // --- modification

    public function test_l_auteur_modifie_son_brouillon_mais_pas_un_rapport_soumis(): void
    {
        $id = Rapports::creer(2, 1, $this->donnees(), $this->maintenant);
        Rapports::modifier(2, $id, ['sales_total' => '10', 'notes' => 'Corrigé'] + $this->donnees());
        $this->assertSame(1000, (int) DB::table('daily_report_rapports')->where('id', $id)->value('sales_cents'));

        Rapports::soumettre(1, $id);
        $this->expectException(AuthorizationException::class);
        Rapports::modifier(2, $id, $this->donnees());
    }

    public function test_update_modifie_un_soumis_mais_jamais_un_valide(): void
    {
        $id = Rapports::creer(2, 1, $this->donnees(), $this->maintenant);
        Rapports::soumettre(1, $id);
        Rapports::modifier(1, $id, ['sales_total' => '7'] + $this->donnees());
        $this->assertSame(700, (int) DB::table('daily_report_rapports')->where('id', $id)->value('sales_cents'));

        Rapports::valider(1, $id);
        $this->expectException(ValidationException::class);
        Rapports::modifier(1, $id, $this->donnees());
    }

    public function test_la_date_et_le_magasin_ne_changent_pas_a_la_modification(): void
    {
        $id = Rapports::creer(2, 1, $this->donnees(), $this->maintenant);

        Rapports::modifier(2, $id, ['report_date' => '2030-01-01'] + $this->donnees());

        $this->assertSame('2026-12-04', DB::table('daily_report_rapports')->where('id', $id)->value('report_date'));
    }

    // --- cycle

    public function test_parcours_brouillon_soumis_valide(): void
    {
        $id = Rapports::creer(2, 1, $this->donnees(), $this->maintenant);

        Rapports::soumettre(1, $id);
        $this->assertSame('submitted', $this->statut($id));
        $this->assertNotNull(DB::table('daily_report_rapports')->where('id', $id)->value('submitted_at'));

        Rapports::valider(1, $id);
        $ligne = DB::table('daily_report_rapports')->where('id', $id)->first();
        $this->assertSame('validated', $ligne->status);
        $this->assertSame(1, (int) $ligne->validated_by);
        $this->assertNotNull($ligne->validated_at);
    }

    public function test_soumettre_exige_le_droit_submit_et_un_brouillon(): void
    {
        $id = Rapports::creer(2, 1, $this->donnees(), $this->maintenant);

        try {
            Rapports::soumettre(2, $id);
            $this->fail('droit submit attendu');
        } catch (AuthorizationException) {
            $this->assertSame('draft', $this->statut($id));
        }

        Rapports::soumettre(1, $id);
        $this->expectException(ValidationException::class);
        Rapports::soumettre(1, $id);
    }

    public function test_valider_exige_approve_et_un_soumis(): void
    {
        $id = Rapports::creer(2, 1, $this->donnees(), $this->maintenant);

        try {
            Rapports::valider(1, $id);
            $this->fail('un brouillon ne se valide pas');
        } catch (ValidationException) {
        }

        Rapports::soumettre(1, $id);
        $this->donner(5, 'daily_report.view', 1);

        try {
            Rapports::valider(5, $id);
            $this->fail('droit approve attendu');
        } catch (AuthorizationException) {
            $this->assertSame('submitted', $this->statut($id));
        }
    }

    public function test_renvoyer_au_brouillon_exige_un_motif_et_garde_la_trace(): void
    {
        $id = Rapports::creer(2, 1, $this->donnees(), $this->maintenant);
        Rapports::soumettre(1, $id);

        try {
            Rapports::renvoyer(1, $id, '   ');
            $this->fail('motif attendu');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('motif', $e->errors());
        }

        Rapports::renvoyer(1, $id, 'Ventes à revoir');

        $ligne = DB::table('daily_report_rapports')->where('id', $id)->first();
        $this->assertSame('draft', $ligne->status);
        $this->assertSame('Ventes à revoir', $ligne->return_reason);
        $this->assertSame(1, (int) $ligne->returned_by);
        $this->assertNotNull($ligne->returned_at);
        $this->assertNull($ligne->submitted_at);

        // Nouvelle soumission : le motif précédent est effacé.
        Rapports::soumettre(1, $id);
        $this->assertNull(DB::table('daily_report_rapports')->where('id', $id)->value('return_reason'));
    }

    public function test_un_rapport_valide_ne_se_renvoie_pas(): void
    {
        $id = $this->rapport(['status' => 'validated', 'report_date' => '2026-12-04']);

        $this->expectException(ValidationException::class);
        Rapports::renvoyer(1, $id, 'Trop tard');
    }

    public function test_un_gerant_ne_touche_pas_au_magasin_d_un_autre(): void
    {
        $id = Rapports::creer(2, 1, $this->donnees(), $this->maintenant);
        Rapports::soumettre(1, $id);

        // Carl gère le magasin 2 : le rapport du magasin 1 n'existe pas pour lui (404 identique à un rapport inconnu).
        foreach ([fn () => Rapports::valider(3, $id), fn () => Rapports::renvoyer(3, $id, 'x'), fn () => Rapports::supprimer(3, $id), fn () => Rapports::ouvrir(3, $id)] as $action) {
            try {
                $action();
                $this->fail('404 attendu');
            } catch (NotFoundHttpException) {
            }
        }

        $this->assertSame('submitted', $this->statut($id));
        $this->assertSame(1, DB::table('daily_report_rapports')->count());
    }

    public function test_dora_globale_valide_dans_tous_les_magasins(): void
    {
        $a = $this->rapport(['store_id' => 1, 'status' => 'submitted', 'report_date' => '2026-12-04']);
        $b = $this->rapport(['store_id' => 2, 'status' => 'submitted', 'report_date' => '2026-12-04']);

        Rapports::valider(4, $a);
        Rapports::valider(4, $b);

        $this->assertSame('validated', $this->statut($a));
        $this->assertSame('validated', $this->statut($b));
    }

    // --- lecture et suppression

    public function test_sans_view_l_auteur_ne_voit_que_ses_rapports(): void
    {
        $mien = $this->rapport(['author_id' => 2, 'report_date' => '2026-12-01']);
        $autre = $this->rapport(['author_id' => 1, 'report_date' => '2026-12-02']);

        $this->assertSame($mien, (int) Rapports::ouvrir(2, $mien)->id);
        $this->assertSame([$mien], array_map(fn ($r) => (int) $r->id, Rapports::lister(2)));

        $this->expectException(NotFoundHttpException::class);
        Rapports::ouvrir(2, $autre);
    }

    public function test_un_inconnu_ne_voit_rien(): void
    {
        $id = $this->rapport();

        $this->assertSame([], Rapports::lister(5));
        $this->expectException(NotFoundHttpException::class);
        Rapports::ouvrir(5, $id);
    }

    public function test_lister_filtre_par_magasin_statut_et_periode_et_reste_dans_le_perimetre(): void
    {
        $a = $this->rapport(['store_id' => 1, 'status' => 'draft', 'report_date' => '2026-12-01']);
        $b = $this->rapport(['store_id' => 1, 'status' => 'submitted', 'report_date' => '2026-12-05']);
        $c = $this->rapport(['store_id' => 2, 'status' => 'submitted', 'report_date' => '2026-12-05']);
        $ids = fn (array $lignes): array => array_map(fn ($r) => (int) $r->id, $lignes);

        $this->assertSame([$b, $a], $ids(Rapports::lister(1)));
        $this->assertSame([$b], $ids(Rapports::lister(1, ['status' => 'submitted'])));
        $this->assertSame([$a], $ids(Rapports::lister(1, ['from' => '2026-12-01', 'to' => '2026-12-03'])));
        // Alice ne voit pas le magasin 2, même en le demandant ; Dora (globale) voit les deux.
        $this->assertSame([], $ids(Rapports::lister(1, ['store_id' => '2'])));
        $this->assertEqualsCanonicalizing([$a, $b, $c], $ids(Rapports::lister(4)));
        $this->assertSame([$c], $ids(Rapports::lister(4, ['store_id' => '2'])));
    }

    public function test_actions_possibles_selon_les_droits_et_l_etat(): void
    {
        $id = $this->rapport(['status' => 'submitted', 'author_id' => 2, 'report_date' => '2026-12-04']);

        $this->assertSame(
            ['modifier' => true, 'soumettre' => false, 'valider' => true, 'renvoyer' => true, 'supprimer' => true],
            Rapports::actions(1, Rapports::ouvrir(1, $id)),
        );
        $this->assertSame(
            ['modifier' => false, 'soumettre' => false, 'valider' => false, 'renvoyer' => false, 'supprimer' => false],
            Rapports::actions(2, Rapports::ouvrir(2, $id)),
        );
    }

    public function test_supprimer_est_definitif_et_permet_de_recreer_le_jour(): void
    {
        $id = Rapports::creer(2, 1, $this->donnees(), $this->maintenant);

        try {
            Rapports::supprimer(2, $id);
            $this->fail('droit delete attendu');
        } catch (AuthorizationException) {
        }

        Rapports::supprimer(1, $id);
        $this->assertSame(0, DB::table('daily_report_rapports')->count());

        $this->assertGreaterThan(0, Rapports::creer(2, 1, $this->donnees(), $this->maintenant));
    }

    public function test_magasins_de_creation_et_de_lecture(): void
    {
        $this->assertSame([1 => 'Magasin 1'], Rapports::magasinsDeCreation(2));
        $this->assertSame([1 => 'Magasin 1', 2 => 'Magasin 2'], Rapports::magasinsLisibles(4));
        $this->assertSame([], Rapports::magasinsDeCreation(4), 'Dora sans create');
        $this->assertSame([], Rapports::magasinsDeCreation(5));
    }

    // --- notifications

    public function test_la_soumission_previent_les_detenteurs_de_approve_du_magasin_globaux_compris(): void
    {
        $id = Rapports::creer(2, 1, $this->donnees(), $this->maintenant);
        Rapports::soumettre(1, $id);

        $this->assertCount(1, $this->notificateur->envois);
        $envoi = $this->notificateur->envois[0];
        $this->assertSame('daily-report:soumission', $envoi['type']);
        $this->assertEqualsCanonicalizing([4], $envoi['destinataires'], 'Alice a soumis (exclue), Dora est globale, Carl gère un autre magasin');
        $this->assertSame('/extensions/daily-report/'.$id, $envoi['chemin']);
        $this->assertSame([['daily_report.approve', 1]], $this->droitsMagasin->recherches, 'les approbateurs sont cherchés par le contrat DetenteursMagasin');
    }

    public function test_la_validation_et_le_renvoi_previennent_l_auteur(): void
    {
        $id = Rapports::creer(2, 1, $this->donnees(), $this->maintenant);
        Rapports::soumettre(1, $id);
        $this->notificateur->envois = [];

        Rapports::renvoyer(1, $id, 'À revoir');
        Rapports::soumettre(1, $id);
        $this->notificateur->envois = [];
        Rapports::valider(1, $id);

        $this->assertCount(1, $this->notificateur->envois);
        $this->assertSame([2], $this->notificateur->envois[0]['destinataires']);
        $this->assertSame('daily-report:decision', $this->notificateur->envois[0]['type']);
    }

    public function test_une_notification_en_panne_n_annule_pas_l_operation(): void
    {
        $id = Rapports::creer(2, 1, $this->donnees(), $this->maintenant);
        $this->notificateur->enPanne = true;

        Rapports::soumettre(1, $id);

        $this->assertSame('submitted', $this->statut($id));
    }

    // --- validation automatique

    public function test_valider_auto_utilise_le_fuseau_du_magasin_la_veille_et_le_rattrapage(): void
    {
        Reglages::enregistrer(1, 1, ['actif' => true, 'heure_validation_auto' => '02:00']);
        $this->fuseau(1, 'Asia/Tokyo');
        $veille = $this->rapport(['status' => 'submitted', 'report_date' => '2026-12-03']);
        $aujourdhui = $this->rapport(['status' => 'submitted', 'report_date' => '2026-12-04', 'store_id' => 1, 'author_id' => 3]);

        // 16 h UTC le 3 = 1 h le 4 à Tokyo : trop tôt.
        $this->assertSame(0, Rapports::validerAuto(CarbonImmutable::parse('2026-12-03 16:00:00', 'UTC'))['valides']);
        // 17 h UTC = 2 h à Tokyo : la veille locale (le 3) est validée, pas le jour courant.
        $this->assertSame(1, Rapports::validerAuto(CarbonImmutable::parse('2026-12-03 17:00:00', 'UTC'))['valides']);
        $this->assertSame('validated', $this->statut($veille));
        $this->assertSame('submitted', $this->statut($aujourdhui));
        $this->assertNull(DB::table('daily_report_rapports')->where('id', $veille)->value('validated_by'));
        $this->assertNotNull(DB::table('daily_report_rapports')->where('id', $veille)->value('validated_at'));

        // Relance (ou rattrapage plus tard dans la journée) : rien de plus.
        $this->assertSame(0, Rapports::validerAuto(CarbonImmutable::parse('2026-12-03 20:00:00', 'UTC'))['valides']);
    }

    public function test_valider_auto_rattrape_une_execution_manquee_valide_un_brouillon_et_previent_l_auteur(): void
    {
        Reglages::enregistrer(1, 1, ['actif' => true, 'heure_validation_auto' => '01:00']);
        $id = $this->rapport(['status' => 'draft', 'report_date' => '2026-12-03', 'author_id' => 2]);

        $resultat = Rapports::validerAuto(CarbonImmutable::parse('2026-12-04 09:00:00', 'UTC'));

        $this->assertSame(1, $resultat['valides']);
        $this->assertSame('validated', $this->statut($id));
        $this->assertSame([2], $this->notificateur->envois[0]['destinataires']);
        $this->assertSame('daily-report:decision', $this->notificateur->envois[0]['type']);
    }

    public function test_valider_auto_ignore_les_magasins_sans_reglage_ou_desactives(): void
    {
        $sans = $this->rapport(['store_id' => 1, 'status' => 'submitted', 'report_date' => '2026-12-03']);
        Reglages::enregistrer(3, 2, ['actif' => false, 'heure_validation_auto' => '01:00']);
        $inactif = $this->rapport(['store_id' => 2, 'status' => 'submitted', 'report_date' => '2026-12-03']);

        $resultat = Rapports::validerAuto(CarbonImmutable::parse('2026-12-04 09:00:00', 'UTC'));

        $this->assertSame(0, $resultat['valides']);
        $this->assertSame('submitted', $this->statut($sans));
        $this->assertSame('submitted', $this->statut($inactif));
    }
}
