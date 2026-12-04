<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport\Http;

use Illuminate\Contracts\View\Factory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Kintai\Bundles\DailyReport\Rapports;
use Kintai\Bundles\DailyReport\Reglages;
use Kintai\Bundles\DailyReport\Retour;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Pages et actions des rapports journaliers. Le contrôleur ne décide rien : droits par magasin, 404 hors périmètre,
 * règles d'état et validation sont dans `Rapports` (qui lève 403/404/422, rendus par le noyau). Le bouton retour d'un
 * rapport ramène à la liste d'origine, filtres compris : l'adresse de la liste voyage dans `?retour=` puis dans un
 * champ caché, et n'est acceptée que si elle appartient au bundle (`Retour`). Les pages ne sont pas mises en cache.
 */
final class RapportsController
{
    public function __construct(private readonly Factory $vues) {}

    public function index(Request $request): Response
    {
        $acteur = $this->acteur($request);
        $filtres = [];

        foreach (['store_id', 'status', 'from', 'to'] as $cle) {
            $valeur = $request->query($cle);
            $filtres[$cle] = is_scalar($valeur) ? trim((string) $valeur) : '';
        }

        return $this->page('index', [
            'rapports' => Rapports::lister($acteur, $filtres),
            'magasins' => Rapports::magasinsLisibles($acteur),
            'reglables' => Rapports::magasinsDeReglage($acteur),
            'filtres' => $filtres,
            'peut_creer' => Rapports::magasinsDeCreation($acteur) !== [],
            // Adresse de cette liste (filtres compris), à laquelle chaque fiche saura revenir.
            'retour' => $this->listeActuelle($request),
        ]);
    }

    public function create(Request $request): Response
    {
        $magasins = Rapports::magasinsDeCreation($this->acteur($request));

        return $this->page('formulaire', [
            'mode' => 'create', 'magasins' => $magasins, 'rapport' => null, 'retour' => $this->retour($request),
            'store_id' => (int) $request->query('store_id', array_key_first($magasins) ?? 0),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $id = Rapports::creer($this->acteur($request), (int) $request->input('store_id'), $request->only(['report_date', 'sales_total', 'customer_count', 'labor_cost', 'waste_total', 'notes']));

        return $this->vers($request, $id)->with('statut', __('daily_report.created'));
    }

    public function show(Request $request): Response
    {
        $acteur = $this->acteur($request);
        $rapport = Rapports::ouvrir($acteur, (int) $request->route('rapport'));

        return $this->page('fiche', [
            'rapport' => $rapport, 'actions' => Rapports::actions($acteur, $rapport), 'retour' => $this->retour($request),
        ]);
    }

    public function edit(Request $request): Response
    {
        $acteur = $this->acteur($request);
        $rapport = Rapports::ouvrir($acteur, (int) $request->route('rapport'));

        // Seul l'écran est protégé ici : l'enregistrement revérifie tout dans `Rapports::modifier`.
        if (! Rapports::actions($acteur, $rapport)['modifier']) {
            throw new NotFoundHttpException(__('daily_report.error_not_found'));
        }

        return $this->page('formulaire', [
            'mode' => 'edit', 'magasins' => [(int) $rapport->store_id => (string) $rapport->magasin], 'rapport' => $rapport,
            'retour' => $this->retour($request), 'store_id' => (int) $rapport->store_id,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $id = (int) $request->route('rapport');
        Rapports::modifier($this->acteur($request), $id, $request->only(['sales_total', 'customer_count', 'labor_cost', 'waste_total', 'notes']));

        return $this->vers($request, $id)->with('statut', __('daily_report.updated'));
    }

    public function soumettre(Request $request): RedirectResponse
    {
        $id = (int) $request->route('rapport');
        Rapports::soumettre($this->acteur($request), $id);

        return $this->vers($request, $id)->with('statut', __('daily_report.submitted'));
    }

    public function valider(Request $request): RedirectResponse
    {
        $id = (int) $request->route('rapport');
        Rapports::valider($this->acteur($request), $id);

        return $this->vers($request, $id)->with('statut', __('daily_report.validated'));
    }

    public function renvoyer(Request $request): RedirectResponse
    {
        $id = (int) $request->route('rapport');
        Rapports::renvoyer($this->acteur($request), $id, is_string($request->input('motif')) ? $request->input('motif') : '');

        return $this->vers($request, $id)->with('statut', __('daily_report.returned'));
    }

    public function supprimer(Request $request): RedirectResponse
    {
        Rapports::supprimer($this->acteur($request), (int) $request->route('rapport'));

        // Après la suppression, retour direct à la liste d'origine.
        return redirect($this->retour($request))->with('statut', __('daily_report.deleted'));
    }

    public function reglages(Request $request): Response
    {
        $magasin = $this->magasinReglable($request);

        return $this->page('reglages', [
            'store_id' => $magasin['id'], 'magasin' => $magasin['nom'], 'reglages' => Reglages::pour($magasin['id']), 'retour' => $this->retour($request),
        ]);
    }

    public function enregistrerReglages(Request $request): RedirectResponse
    {
        $magasin = $this->magasinReglable($request);
        Reglages::enregistrer($this->acteur($request), $magasin['id'], ['actif' => $request->boolean('actif'), 'heure_validation_auto' => $request->input('heure_validation_auto')]);

        return redirect(route('bundle.daily-report.settings', ['store' => $magasin['id'], 'retour' => $this->retour($request)], false))->with('statut', __('daily_report.settings_saved'));
    }

    /**
     * @return array{id: int, nom: string}
     */
    private function magasinReglable(Request $request): array
    {
        $id = (int) $request->route('store');
        $nom = Rapports::magasinsDeReglage($this->acteur($request))[$id] ?? null;

        // Magasin inconnu ou hors périmètre : même 404 (aucune fuite).
        if ($nom === null) {
            throw new NotFoundHttpException(__('daily_report.error_not_found'));
        }

        return ['id' => $id, 'nom' => $nom];
    }

    /** Redirection vers la fiche, en gardant l'adresse de la liste d'origine. */
    private function vers(Request $request, int $id): RedirectResponse
    {
        return redirect(route('bundle.daily-report.show', ['rapport' => $id, 'retour' => $this->retour($request)], false));
    }

    /** Liste d'origine reçue (paramètre d'URL ou champ caché), assainie ; à défaut, la liste sans filtre. */
    private function retour(Request $request): string
    {
        return Retour::assainir($request->input('retour', $request->query('retour')), $this->base());
    }

    /** Adresse de la page courante (liste filtrée), assainie par la même règle. */
    private function listeActuelle(Request $request): string
    {
        return Retour::assainir($request->getRequestUri(), $this->base());
    }

    private function base(): string
    {
        return route('bundle.daily-report.index', [], false);
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    private function page(string $vue, array $donnees): Response
    {
        return response($this->vues->first(['daily-report::'.$vue], $donnees)->render())
            ->header('Cache-Control', 'no-store, private');
    }

    private function acteur(Request $request): int
    {
        return (int) $request->user()?->id;
    }
}
