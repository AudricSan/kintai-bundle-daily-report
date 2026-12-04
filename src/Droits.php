<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Périmètre des permissions d'un utilisateur, lu dans les rôles du noyau (`role_assignments` + `role_permissions`).
 * Le middleware `permission:` du noyau ne dit que « détenue quelque part » : chaque action sur un rapport doit savoir où.
 * Même sémantique que le noyau : `store_id` nul = rôle global, sinon rôle limité à ce magasin.
 * Couplage au schéma des rôles du noyau, assumé (le contrat n'expose pas de permission par magasin).
 */
final class Droits
{
    /** Permission détenue sur toute l'organisation (rôle global). */
    public static function global(int $userId, string $cle): bool
    {
        return self::requete($userId, $cle)->whereNull('ra.store_id')->exists();
    }

    /**
     * Magasins où la permission est détenue par un rôle limité à ce magasin (hors rôle global).
     *
     * @return list<int>
     */
    public static function magasins(int $userId, string $cle): array
    {
        $ids = self::requete($userId, $cle)->whereNotNull('ra.store_id')->distinct()->orderBy('ra.store_id')->pluck('ra.store_id');

        return array_values(array_map(intval(...), $ids->all()));
    }

    /** Permission détenue pour ce magasin (global ou propre à ce magasin). */
    public static function peut(int $userId, string $cle, int $magasinId): bool
    {
        return self::global($userId, $cle) || in_array($magasinId, self::magasins($userId, $cle), true);
    }

    /**
     * Utilisateurs qui détiennent la permission pour ce magasin : rôle propre au magasin ou rôle global (sans filtre sur
     * l'affectation au magasin, un approbateur global n'y est pas forcément affecté).
     *
     * @return list<int>
     */
    public static function detenteurs(string $cle, int $magasinId): array
    {
        $ids = DB::table('role_assignments as ra')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'ra.role_id')
            ->where('rp.cle', $cle)
            ->where(fn (Builder $q) => $q->whereNull('ra.store_id')->orWhere('ra.store_id', $magasinId))
            ->distinct()->orderBy('ra.user_id')->pluck('ra.user_id');

        return array_values(array_map(intval(...), $ids->all()));
    }

    private static function requete(int $userId, string $cle): Builder
    {
        return DB::table('role_assignments as ra')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'ra.role_id')
            ->where('ra.user_id', $userId)
            ->where('rp.cle', $cle);
    }
}
