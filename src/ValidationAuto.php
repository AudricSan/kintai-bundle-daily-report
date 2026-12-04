<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport;

use Kintai\Contract\Cron\TacheCron;
use Kintai\Contract\Cron\TenantContext;

/**
 * Tâche `auto-validate` : chaque heure, valide d'office le rapport de la veille des magasins dont l'heure de validation
 * automatique est atteinte (voir `Rapports::validerAuto`). Idempotente : la relancer ne change rien.
 */
final class ValidationAuto implements TacheCron
{
    public function cle(): string
    {
        return 'auto-validate';
    }

    public function frequence(): string
    {
        return '0 * * * *';
    }

    public function executer(TenantContext $tenant): void
    {
        Rapports::validerAuto();
    }
}
