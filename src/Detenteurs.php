<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Utilisateurs qui détiennent une permission pour un magasin, lus dans les rôles du noyau (`role_assignments` +
 * `role_permissions`). Le contrat (`DroitsMagasin`, révision 6) répond « cet utilisateur peut-il ? » mais n'expose aucune
 * recherche inverse « qui peut ? » : cette lecture, pour retrouver les approbateurs à notifier, reste donc un couplage au
 * schéma des rôles du noyau, assumé, à remplacer dès que le contrat offre l'équivalent. Les droits eux-mêmes passent par
 * `DroitsMagasin`.
 */
final class Detenteurs
{
    /**
     * Utilisateurs qui détiennent la permission pour ce magasin : rôle propre au magasin ou rôle global (sans filtre sur
     * l'affectation au magasin, un approbateur global n'y est pas forcément affecté).
     *
     * @return list<int>
     */
    public static function de(string $cle, int $magasinId): array
    {
        $ids = DB::table('role_assignments as ra')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'ra.role_id')
            ->where('rp.cle', $cle)
            ->where(fn (Builder $q) => $q->whereNull('ra.store_id')->orWhere('ra.store_id', $magasinId))
            ->distinct()->orderBy('ra.user_id')->pluck('ra.user_id');

        return array_values(array_map(intval(...), $ids->all()));
    }
}
