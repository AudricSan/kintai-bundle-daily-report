<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport;

use Kintai\Contract\Notifications\TypeDeNotification;

/** Type de notification « décision sur mon rapport » (identifiant global `daily-report:decision`) : validé ou renvoyé au brouillon. */
final class TypeDecision implements TypeDeNotification
{
    public function cle(): string
    {
        return 'decision';
    }

    public function libelle(): string
    {
        return 'daily_report.notif_type_decision';
    }
}
