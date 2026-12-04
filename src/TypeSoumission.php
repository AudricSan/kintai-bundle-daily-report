<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport;

use Kintai\Contract\Notifications\TypeDeNotification;

/** Type de notification « rapport à valider » (identifiant global `daily-report:soumission`) : envoyé aux validateurs du magasin. */
final class TypeSoumission implements TypeDeNotification
{
    public function cle(): string
    {
        return 'soumission';
    }

    public function libelle(): string
    {
        return 'daily_report.notif_type_submitted';
    }
}
