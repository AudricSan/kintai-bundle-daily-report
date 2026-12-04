<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Kintai\Contract\Droits\DetenteursMagasin;
use Kintai\Contract\Droits\DroitsMagasin;
use Kintai\Contract\Notifications\Notificateur;
use stdClass;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Rapports journaliers (table `daily_report_rapports`) : un rapport par magasin et par jour, cycle propre au bundle
 * `draft` -> `submitted` -> `validated`, avec retour `submitted` -> `draft` motivé. Les droits sont évalués par magasin
 * (service `DroitsMagasin` du contrat) ; le contrôleur ne décide rien. Refus : 404 identique pour un rapport inconnu ou hors périmètre (aucune
 * fuite), 403 si le rapport est lisible mais l'action interdite, 422 pour une règle d'état ou de saisie.
 * Les tables du noyau (`stores`, `users`) sont lues par requêtes, jamais écrites.
 */
final class Rapports
{
    public const TABLE = 'daily_report_rapports';

    public const BROUILLON = 'draft';

    public const SOUMIS = 'submitted';

    public const VALIDE = 'validated';

    public const STATUTS = [self::BROUILLON, self::SOUMIS, self::VALIDE];

    private const NOTES_MAX = 2000;

    private const MOTIF_MAX = 500;

    private const LIMITE_LISTE = 500;

    private const CHEMIN = '/extensions/daily-report';

    // ---------------------------------------------------------------- lecture

    /**
     * Rapport avec `magasin` (nom), `fuseau`, `auteur` et `validateur` (noms) ; lisible par qui a `view` sur le magasin, ou par son auteur.
     *
     * @throws NotFoundHttpException
     */
    public static function ouvrir(int $acteurId, int $id): stdClass
    {
        $rapport = DB::table(self::TABLE.' as r')
            ->join('stores as s', 's.id', '=', 'r.store_id')
            ->leftJoin('users as u', 'u.id', '=', 'r.author_id')
            ->leftJoin('users as v', 'v.id', '=', 'r.validated_by')
            ->whereNull('s.deleted_at')
            ->where('r.id', $id)
            ->select('r.*', 's.nom as magasin', 's.fuseau', 'u.nom as auteur', 'v.nom as validateur')
            ->first();

        if (! $rapport instanceof stdClass || ! self::peutLire($acteurId, $rapport)) {
            throw new NotFoundHttpException(__('daily_report.error_not_found'));
        }

        return $rapport;
    }

    /**
     * Rapports visibles : ceux des magasins où l'on a `view`, plus les siens ; filtres `store_id`, `status`, `from`, `to`.
     *
     * @param  array<string, mixed>  $filtres
     * @return list<stdClass>
     */
    public static function lister(int $acteurId, array $filtres = []): array
    {
        $requete = DB::table(self::TABLE.' as r')
            ->join('stores as s', 's.id', '=', 'r.store_id')
            ->leftJoin('users as u', 'u.id', '=', 'r.author_id')
            ->whereNull('s.deleted_at');

        $visibles = self::droits()->magasinsPour($acteurId, 'daily_report.view');
        if ($visibles !== null) {
            $requete->where(fn ($q) => $q->whereIn('r.store_id', $visibles)->orWhere('r.author_id', $acteurId));
        }

        $magasin = self::entier($filtres['store_id'] ?? null);
        if ($magasin > 0) {
            $requete->where('r.store_id', $magasin);
        }

        $statut = $filtres['status'] ?? null;
        if (is_string($statut) && in_array($statut, self::STATUTS, true)) {
            $requete->where('r.status', $statut);
        }

        foreach (['from' => '>=', 'to' => '<='] as $cle => $operateur) {
            $date = $filtres[$cle] ?? null;
            if (is_string($date) && self::dateValide($date)) {
                $requete->where('r.report_date', $operateur, $date);
            }
        }

        /** @var list<stdClass> $lignes */
        $lignes = $requete
            ->select('r.*', 's.nom as magasin', 'u.nom as auteur')
            ->orderByDesc('r.report_date')->orderByDesc('r.id')
            ->limit(self::LIMITE_LISTE)
            ->get()->all();

        return $lignes;
    }

    /**
     * Magasins proposés dans les filtres de la liste : lecture (`view`) ou création (`create`).
     *
     * @return array<int, string> identifiant => nom
     */
    public static function magasinsLisibles(int $acteurId): array
    {
        return self::magasinsDe($acteurId, ['daily_report.view', 'daily_report.create']);
    }

    /**
     * Magasins où l'on peut créer un rapport.
     *
     * @return array<int, string> identifiant => nom
     */
    public static function magasinsDeCreation(int $acteurId): array
    {
        return self::magasinsDe($acteurId, ['daily_report.create']);
    }

    /**
     * Magasins dont l'acteur peut régler les rapports (`update`).
     *
     * @return array<int, string> identifiant => nom
     */
    public static function magasinsDeReglage(int $acteurId): array
    {
        return self::magasinsDe($acteurId, ['daily_report.update']);
    }

    /**
     * Ce que l'acteur peut faire sur ce rapport maintenant (droits du magasin et état du rapport).
     *
     * @return array{modifier: bool, soumettre: bool, valider: bool, renvoyer: bool, supprimer: bool}
     */
    public static function actions(int $acteurId, object $rapport): array
    {
        $statut = (string) $rapport->status;
        $magasin = (int) $rapport->store_id;
        $approuve = $statut === self::SOUMIS && self::droits()->peut($acteurId, 'daily_report.approve', $magasin);

        return [
            'modifier' => $statut !== self::VALIDE && self::peutModifier($acteurId, $rapport),
            'soumettre' => $statut === self::BROUILLON && self::droits()->peut($acteurId, 'daily_report.submit', $magasin),
            'valider' => $approuve,
            'renvoyer' => $approuve,
            'supprimer' => self::droits()->peut($acteurId, 'daily_report.delete', $magasin),
        ];
    }

    // ---------------------------------------------------------------- écriture

    /**
     * Crée un brouillon : `report_date`, `sales_total`, `customer_count`, `labor_cost`, `waste_total`, `notes`.
     * Date passée (jour local du magasin) refusée, sauf à qui a `daily_report.update` sur le magasin.
     *
     * @param  array<string, mixed>  $donnees
     * @return int identifiant du rapport
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public static function creer(int $acteurId, int $storeId, array $donnees, ?CarbonImmutable $maintenant = null): int
    {
        // Droit d'abord : un magasin hors périmètre n'apprend rien (ni existence, ni fuseau).
        if (! self::droits()->peut($acteurId, 'daily_report.create', $storeId)) {
            throw new AuthorizationException(__('daily_report.error_forbidden'));
        }

        $fuseau = DB::table('stores')->where('id', $storeId)->whereNull('deleted_at')->value('fuseau');

        if (! is_string($fuseau)) {
            throw new AuthorizationException(__('daily_report.error_forbidden'));
        }

        if (! Reglages::pour($storeId)['actif']) {
            throw ValidationException::withMessages(['store_id' => __('daily_report.error_disabled')]);
        }

        $erreurs = [];
        $date = trim(self::texte($donnees['report_date'] ?? ''));

        if (! self::dateValide($date)) {
            $erreurs['report_date'] = __('daily_report.error_date');
        }

        $valeurs = self::valeurs($donnees, $erreurs);

        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }

        $aujourdhui = ($maintenant ?? CarbonImmutable::now('UTC'))->setTimezone(new DateTimeZone($fuseau))->format('Y-m-d');

        if ($date < $aujourdhui && ! self::droits()->peut($acteurId, 'daily_report.update', $storeId)) {
            throw ValidationException::withMessages(['report_date' => __('daily_report.error_past_date')]);
        }

        return self::inserer($acteurId, $storeId, $date, $valeurs);
    }

    /**
     * Insère la ligne ; deux créations simultanées pour le même jour : la seconde échoue sur l'index unique, rendue en
     * erreur de validation (le contrôle préalable seul ne suffit pas).
     *
     * @param  array{sales_cents: int, customer_count: int, labor_cost_cents: int, waste_cents: int, notes: ?string}  $valeurs
     *
     * @throws ValidationException
     */
    public static function inserer(int $acteurId, int $storeId, string $date, array $valeurs): int
    {
        $existe = ValidationException::withMessages(['report_date' => __('daily_report.error_exists', ['date' => $date])]);

        if (DB::table(self::TABLE)->where('store_id', $storeId)->where('report_date', $date)->exists()) {
            throw $existe;
        }

        try {
            return (int) DB::table(self::TABLE)->insertGetId([
                ...$valeurs,
                'store_id' => $storeId,
                'author_id' => $acteurId,
                'report_date' => $date,
                'status' => self::BROUILLON,
                'created_at' => self::maintenant(),
                'updated_at' => self::maintenant(),
            ]);
        } catch (QueryException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                throw $existe;
            }

            throw $e;
        }
    }

    /**
     * Modifie les montants et les notes (jamais le magasin, la date ni le statut). Brouillon : son auteur ou `update` ;
     * soumis : `update` ; validé : verrouillé.
     *
     * @param  array<string, mixed>  $donnees
     *
     * @throws NotFoundHttpException
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public static function modifier(int $acteurId, int $id, array $donnees): void
    {
        $rapport = self::ouvrir($acteurId, $id);

        if (! self::peutModifier($acteurId, $rapport)) {
            throw new AuthorizationException(__('daily_report.error_forbidden'));
        }

        if ($rapport->status === self::VALIDE) {
            throw ValidationException::withMessages(['statut' => __('daily_report.error_locked')]);
        }

        $erreurs = [];
        $valeurs = self::valeurs($donnees, $erreurs);

        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }

        // Conditionnée à l'état lu : un validé (ou renvoyé) entre-temps n'est pas écrasé.
        $touchees = DB::table(self::TABLE)->where('id', $id)->where('status', $rapport->status)->update([...$valeurs, 'updated_at' => self::maintenant()]);

        if ($touchees !== 1) {
            throw ValidationException::withMessages(['statut' => __('daily_report.error_state')]);
        }
    }

    /**
     * Brouillon -> soumis (droit `daily_report.submit`). Efface le motif du dernier renvoi ; prévient les validateurs.
     *
     * @throws NotFoundHttpException
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public static function soumettre(int $acteurId, int $id): void
    {
        $rapport = self::ouvrir($acteurId, $id);

        if (! self::droits()->peut($acteurId, 'daily_report.submit', (int) $rapport->store_id)) {
            throw new AuthorizationException(__('daily_report.error_forbidden'));
        }

        DB::transaction(function () use ($id, $rapport, $acteurId): void {
            // `returned_by` et `returned_at` restent : un rapport déjà renvoyé n'est plus validé automatiquement.
            $touchees = DB::table(self::TABLE)->where('id', $id)->where('status', self::BROUILLON)
                ->update(['status' => self::SOUMIS, 'submitted_at' => self::maintenant(), 'return_reason' => null, 'updated_at' => self::maintenant()]);

            if ($touchees !== 1) {
                throw ValidationException::withMessages(['statut' => __('daily_report.error_state')]);
            }

            DB::afterCommit(fn () => self::notifier(
                array_values(array_diff(app(DetenteursMagasin::class)->detenteurs('daily_report.approve', (int) $rapport->store_id), [$acteurId])),
                'daily-report:soumission', 'daily_report.notif_submitted', $rapport,
            ));
        });
    }

    /**
     * Soumis -> validé (droit `daily_report.approve` sur le magasin) ; l'auteur est prévenu.
     *
     * @throws NotFoundHttpException
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public static function valider(int $acteurId, int $id): void
    {
        $rapport = self::ouvrir($acteurId, $id);

        if (! self::droits()->peut($acteurId, 'daily_report.approve', (int) $rapport->store_id)) {
            throw new AuthorizationException(__('daily_report.error_forbidden'));
        }

        DB::transaction(function () use ($id, $rapport, $acteurId): void {
            $touchees = DB::table(self::TABLE)->where('id', $id)->where('status', self::SOUMIS)
                ->update(['status' => self::VALIDE, 'validated_by' => $acteurId, 'validated_at' => self::maintenant(), 'updated_at' => self::maintenant()]);

            if ($touchees !== 1) {
                throw ValidationException::withMessages(['statut' => __('daily_report.error_state')]);
            }

            DB::afterCommit(fn () => self::notifier(
                array_values(array_diff([(int) $rapport->author_id], [$acteurId])),
                'daily-report:decision', 'daily_report.notif_validated', $rapport,
            ));
        });
    }

    /**
     * Soumis -> brouillon avec un motif obligatoire (droit `daily_report.approve`) ; l'auteur est prévenu.
     *
     * @throws NotFoundHttpException
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public static function renvoyer(int $acteurId, int $id, string $motif): void
    {
        $rapport = self::ouvrir($acteurId, $id);

        if (! self::droits()->peut($acteurId, 'daily_report.approve', (int) $rapport->store_id)) {
            throw new AuthorizationException(__('daily_report.error_forbidden'));
        }

        $motif = trim($motif);

        if ($motif === '' || mb_strlen($motif) > self::MOTIF_MAX) {
            throw ValidationException::withMessages(['motif' => __('daily_report.error_reason', ['max' => self::MOTIF_MAX])]);
        }

        DB::transaction(function () use ($id, $rapport, $acteurId, $motif): void {
            $touchees = DB::table(self::TABLE)->where('id', $id)->where('status', self::SOUMIS)->update([
                'status' => self::BROUILLON, 'submitted_at' => null, 'return_reason' => $motif,
                'returned_by' => $acteurId, 'returned_at' => self::maintenant(), 'updated_at' => self::maintenant(),
            ]);

            if ($touchees !== 1) {
                throw ValidationException::withMessages(['statut' => __('daily_report.error_state')]);
            }

            DB::afterCommit(fn () => self::notifier(
                array_values(array_diff([(int) $rapport->author_id], [$acteurId])),
                'daily-report:decision', 'daily_report.notif_returned', $rapport, ['reason' => $motif],
            ));
        });
    }

    /**
     * Suppression définitive (droit `daily_report.delete`) : le jour peut être recréé.
     *
     * @throws NotFoundHttpException
     * @throws AuthorizationException
     */
    public static function supprimer(int $acteurId, int $id): void
    {
        $rapport = self::ouvrir($acteurId, $id);

        if (! self::droits()->peut($acteurId, 'daily_report.delete', (int) $rapport->store_id)) {
            throw new AuthorizationException(__('daily_report.error_forbidden'));
        }

        DB::table(self::TABLE)->where('id', $id)->delete();
    }

    // ---------------------------------------------------------------- validation automatique

    /**
     * Valide d'office le rapport de la veille (jour local) des magasins dont l'heure réglée est atteinte. Écarts voulus
     * avec l'ancien bundle : « heure atteinte » (>=) plutôt que « heure égale », pour rattraper une exécution manquée
     * (rejouer ne change rien) ; un rapport déjà renvoyé au brouillon n'est jamais validé d'office. Comme l'ancien, un
     * brouillon est validé aussi. Un magasin en échec est journalisé et n'arrête pas les autres.
     *
     * @return array{valides: int, erreurs: int}
     */
    public static function validerAuto(?CarbonImmutable $maintenant = null): array
    {
        $maintenant ??= CarbonImmutable::now('UTC');
        $resultat = ['valides' => 0, 'erreurs' => 0];

        foreach (Reglages::automatiques() as $reglage) {
            try {
                $local = $maintenant->setTimezone(new DateTimeZone($reglage->fuseau));

                if ($local->format('H:i') < $reglage->heure) {
                    continue;
                }

                $veille = $local->subDay()->format('Y-m-d');
                $rapports = DB::table(self::TABLE)->where('store_id', $reglage->store_id)->where('report_date', $veille)
                    ->where('status', '!=', self::VALIDE)->whereNull('returned_at')->get();

                foreach ($rapports as $rapport) {
                    $touchees = DB::table(self::TABLE)->where('id', $rapport->id)->where('status', '!=', self::VALIDE)
                        ->update(['status' => self::VALIDE, 'validated_by' => null, 'validated_at' => self::maintenant(), 'updated_at' => self::maintenant()]);

                    if ($touchees === 1) {
                        $resultat['valides']++;
                        self::notifier([(int) $rapport->author_id], 'daily-report:decision', 'daily_report.notif_validated_auto', $rapport);
                    }
                }
            } catch (Throwable $e) {
                $resultat['erreurs']++;
                Log::error("Validation automatique des rapports journaliers : magasin {$reglage->store_id} ignoré : {$e->getMessage()}");
            }
        }

        return $resultat;
    }

    // ---------------------------------------------------------------- interne

    /**
     * Envoi tolérant : une notification perdue n'annule jamais une opération déjà faite.
     *
     * @param  list<int>  $destinataires
     * @param  array<string, scalar|null>  $params
     */
    private static function notifier(array $destinataires, string $type, string $titre, object $rapport, array $params = []): void
    {
        if ($destinataires === []) {
            return;
        }

        try {
            $magasin = DB::table('stores')->where('id', $rapport->store_id)->value('nom');

            app(Notificateur::class)->envoyer($destinataires, $type, $titre, [
                'date' => (string) $rapport->report_date,
                'store' => is_string($magasin) ? $magasin : '#'.$rapport->store_id,
                ...$params,
            ], self::CHEMIN.'/'.$rapport->id);
        } catch (Throwable) {
            // Notification perdue.
        }
    }

    /** Droits par magasin calculés par le noyau (contrat, révision 7). */
    private static function droits(): DroitsMagasin
    {
        return app(DroitsMagasin::class);
    }

    private static function peutLire(int $acteurId, object $rapport): bool
    {
        return (int) $rapport->author_id === $acteurId || self::droits()->peut($acteurId, 'daily_report.view', (int) $rapport->store_id);
    }

    /** `update` sur le magasin, ou l'auteur sur son brouillon (avec `create`). L'état « validé » est vérifié à part. */
    private static function peutModifier(int $acteurId, object $rapport): bool
    {
        $magasin = (int) $rapport->store_id;

        return self::droits()->peut($acteurId, 'daily_report.update', $magasin)
            || ($rapport->status === self::BROUILLON && (int) $rapport->author_id === $acteurId && self::droits()->peut($acteurId, 'daily_report.create', $magasin));
    }

    /**
     * @param  list<string>  $cles
     * @return array<int, string>
     */
    private static function magasinsDe(int $acteurId, array $cles): array
    {
        $requete = DB::table('stores')->whereNull('deleted_at')->orderBy('id');
        $ids = [];
        $tous = false;

        foreach ($cles as $cle) {
            $perimetre = self::droits()->magasinsPour($acteurId, $cle);
            $tous = $tous || $perimetre === null;
            $ids = [...$ids, ...($perimetre ?? [])];
        }

        if (! $tous) {
            $requete->whereIn('id', array_values(array_unique($ids)));
        }

        $magasins = [];

        foreach ($requete->get(['id', 'nom']) as $ligne) {
            $magasins[(int) $ligne->id] = (string) $ligne->nom;
        }

        return $magasins;
    }

    /**
     * Montants, clients et notes d'une saisie ; les erreurs s'ajoutent à `$erreurs` (champ => message).
     *
     * @param  array<string, mixed>  $donnees
     * @param  array<string, array<array-key, mixed>|string>  $erreurs
     * @return array{sales_cents: int, customer_count: int, labor_cost_cents: int, waste_cents: int, notes: ?string}
     */
    private static function valeurs(array $donnees, array &$erreurs): array
    {
        $montant = function (string $champ) use ($donnees, &$erreurs): int {
            $valeur = Montants::enCentimes(self::texte($donnees[$champ] ?? ''));

            if ($valeur === null) {
                $erreurs[$champ] = __('daily_report.error_amount');
            }

            return $valeur ?? 0;
        };

        $clients = trim(self::texte($donnees['customer_count'] ?? ''));

        if ($clients !== '' && preg_match('/^\d{1,9}$/', $clients) !== 1) {
            $erreurs['customer_count'] = __('daily_report.error_customers');
        }

        $notes = trim(self::texte($donnees['notes'] ?? ''));

        if (mb_strlen($notes) > self::NOTES_MAX) {
            $erreurs['notes'] = __('daily_report.error_notes', ['max' => self::NOTES_MAX]);
        }

        return [
            'sales_cents' => $montant('sales_total'),
            'customer_count' => isset($erreurs['customer_count']) ? 0 : (int) $clients,
            'labor_cost_cents' => $montant('labor_cost'),
            'waste_cents' => $montant('waste_total'),
            'notes' => $notes === '' ? null : $notes,
        ];
    }

    private static function texte(mixed $valeur): string
    {
        return is_scalar($valeur) ? (string) $valeur : '';
    }

    private static function entier(mixed $valeur): int
    {
        return is_scalar($valeur) && ctype_digit((string) $valeur) ? (int) $valeur : 0;
    }

    private static function dateValide(string $valeur): bool
    {
        // Format d'abord : Carbon lève une exception sur une chaîne qui n'a rien d'une date.
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $valeur) !== 1) {
            return false;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $valeur);

        return $date instanceof CarbonImmutable && $date->format('Y-m-d') === $valeur;
    }

    private static function maintenant(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
