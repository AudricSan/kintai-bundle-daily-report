<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport;

use Kintai\Contract\Bundle;
use Kintai\Contract\Navigation;

/**
 * Bundle officiel « rapports journaliers » : un rapport par magasin et par jour (ventes, clients, coût du personnel,
 * pertes, notes), cycle brouillon -> soumis -> validé propre au bundle (pas de moteur de demandes : voir le README),
 * validation automatique par tâche cron, et ventes fournies au noyau. Il ne dépend que du contrat du noyau
 * (`Kintai\Contract`, révision 4).
 */
final class DailyReportBundle extends Bundle
{
    public function routes(): string
    {
        return 'routes.php';
    }

    public function vues(): string
    {
        return 'resources/views';
    }

    public function langues(): string
    {
        return 'lang';
    }

    public function migrations(): string
    {
        return 'database/migrations';
    }

    /**
     * Toutes évaluées par magasin. `view` : voir tous les rapports du magasin (sinon l'auteur voit les siens) ;
     * `create` : créer un rapport et modifier son brouillon ; `update` : modifier brouillons et rapports soumis, régler le
     * magasin ; `submit` : soumettre ; `approve` : valider ou renvoyer au brouillon ; `delete` : supprimer.
     *
     * @return array<string, list<string>>
     */
    public function permissions(): array
    {
        return ['daily_report' => ['view', 'create', 'update', 'submit', 'approve', 'delete']];
    }

    /** @return list<Navigation> */
    public function navigation(): array
    {
        return [new Navigation('daily_report.nav', 'index', 'daily_report.view', 72)];
    }

    public function fournisseursVentes(): array
    {
        return [new FournisseurVentesRapports];
    }

    public function tachesCron(): array
    {
        return [new ValidationAuto];
    }

    public function typesNotification(): array
    {
        return [new TypeSoumission, new TypeDecision];
    }
}
