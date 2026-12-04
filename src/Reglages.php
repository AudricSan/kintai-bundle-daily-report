<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Kintai\Contract\Droits\DroitsMagasin;

/**
 * Réglages d'un magasin (table `daily_report_reglages`, le bundle ne pouvant pas ajouter de colonne à `stores`) :
 * `actif` (sans lui, plus de nouveau rapport) et `heure_validation_auto` (heure locale « HH:MM » à partir de laquelle le
 * rapport de la veille est validé d'office ; vide = jamais). Sans ligne : actif, pas de validation automatique.
 */
final class Reglages
{
    public const TABLE = 'daily_report_reglages';

    /** @return array{actif: bool, heure_validation_auto: ?string} */
    public static function pour(int $storeId): array
    {
        $ligne = DB::table(self::TABLE)->where('store_id', $storeId)->first();

        if ($ligne === null) {
            return ['actif' => true, 'heure_validation_auto' => null];
        }

        return ['actif' => (bool) $ligne->actif, 'heure_validation_auto' => $ligne->heure_validation_auto === null ? null : (string) $ligne->heure_validation_auto];
    }

    /**
     * Magasins existants dont la validation automatique est réglée.
     *
     * @return list<object{store_id: int, heure: string, fuseau: string}>
     */
    public static function automatiques(): array
    {
        $lignes = DB::table(self::TABLE.' as g')
            ->join('stores as s', 's.id', '=', 'g.store_id')
            ->whereNull('s.deleted_at')
            ->where('g.actif', true)
            ->whereNotNull('g.heure_validation_auto')
            ->orderBy('g.store_id')
            ->get(['g.store_id', 'g.heure_validation_auto as heure', 's.fuseau']);

        /** @var list<object{store_id: int, heure: string, fuseau: string}> $liste */
        $liste = $lignes->map(fn (object $l): object => (object) ['store_id' => (int) $l->store_id, 'heure' => (string) $l->heure, 'fuseau' => (string) $l->fuseau])->all();

        return $liste;
    }

    /**
     * @param  array<string, mixed>  $donnees  `actif` (case cochée), `heure_validation_auto` (« HH:MM » ou vide)
     *
     * @throws AuthorizationException droit `daily_report.update` absent sur ce magasin, ou magasin inconnu (même refus)
     * @throws ValidationException heure invalide
     */
    public static function enregistrer(int $acteurId, int $storeId, array $donnees): void
    {
        if (! app(DroitsMagasin::class)->peut($acteurId, 'daily_report.update', $storeId) || ! DB::table('stores')->where('id', $storeId)->whereNull('deleted_at')->exists()) {
            throw new AuthorizationException(__('daily_report.error_forbidden'));
        }

        $heure = trim((string) ($donnees['heure_validation_auto'] ?? ''));

        if ($heure !== '' && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure) !== 1) {
            throw ValidationException::withMessages(['heure_validation_auto' => __('daily_report.error_time')]);
        }

        DB::table(self::TABLE)->updateOrInsert(
            ['store_id' => $storeId],
            ['actif' => filter_var($donnees['actif'] ?? false, FILTER_VALIDATE_BOOLEAN), 'heure_validation_auto' => $heure === '' ? null : $heure],
        );
    }
}
