<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Kintai\Contract\Ventes\FournisseurVentes;
use Kintai\Contract\Ventes\Vente;

/**
 * Ventes lues par le noyau : le chiffre d'affaires d'un rapport journalier **validé** (un brouillon ou un rapport
 * soumis n'est pas définitif, il n'est pas exposé). `realiseeLe` = début du jour local dans le fuseau du magasin. Seul
 * le chiffre d'affaires passe par le contrat : clients, coût du personnel et pertes restent dans la table du bundle.
 */
final class FournisseurVentesRapports implements FournisseurVentes
{
    public function ventesDu(int $magasinId, CarbonInterface $jour): array
    {
        $fuseau = DB::table('stores')->where('id', $magasinId)->whereNull('deleted_at')->value('fuseau');

        if (! is_string($fuseau)) {
            return [];
        }

        $date = $jour->format('Y-m-d');
        $debut = CarbonImmutable::parse($date.' 00:00:00', new DateTimeZone($fuseau));
        $ventes = [];

        $montants = DB::table(Rapports::TABLE)->where('store_id', $magasinId)->where('report_date', $date)
            ->where('status', Rapports::VALIDE)->orderBy('id')->pluck('sales_cents');

        foreach ($montants as $centimes) {
            $ventes[] = new Vente($magasinId, $debut, (int) $centimes);
        }

        return $ventes;
    }
}
