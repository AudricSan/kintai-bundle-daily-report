@component('layouts.app', ['titre' => __('daily_report.page_title'), 'large' => true])
    <h1>{{ __('daily_report.page_title') }}</h1>
    <p>{{ __('daily_report.page_hint') }}</p>

    @if (session('statut'))
        <p role="status">{{ session('statut') }}</p>
    @endif

    @if ($errors->any())
        <ul role="alert">
            @foreach ($errors->all() as $erreur)
                <li>{{ $erreur }}</li>
            @endforeach
        </ul>
    @endif

    @if ($peut_creer)
        <p><a class="button" href="{{ route('bundle.daily-report.create', ['retour' => $retour]) }}">{{ __('daily_report.new_report') }}</a></p>
    @endif

    {{-- Filtres appliqués dès qu'on change un champ (script ci-dessous) ; sans script, le bouton reste disponible. --}}
    <form method="get" action="{{ route('bundle.daily-report.index') }}" data-filtre-auto>
        <label for="dr-magasin">{{ __('daily_report.filter_store') }}</label>
        <select id="dr-magasin" name="store_id">
            <option value="">{{ __('daily_report.filter_all') }}</option>
            @foreach ($magasins as $id => $nom)
                <option value="{{ $id }}" @selected((string) $filtres['store_id'] === (string) $id)>{{ $nom }}</option>
            @endforeach
        </select>

        <label for="dr-statut">{{ __('daily_report.filter_status') }}</label>
        <select id="dr-statut" name="status">
            <option value="">{{ __('daily_report.filter_all') }}</option>
            @foreach (['draft', 'submitted', 'validated'] as $statut)
                <option value="{{ $statut }}" @selected($filtres['status'] === $statut)>{{ __('daily_report.status_'.$statut) }}</option>
            @endforeach
        </select>

        <label for="dr-du">{{ __('daily_report.filter_from') }}</label>
        <input id="dr-du" type="date" name="from" value="{{ $filtres['from'] }}">

        <label for="dr-au">{{ __('daily_report.filter_to') }}</label>
        <input id="dr-au" type="date" name="to" value="{{ $filtres['to'] }}">

        <noscript><button class="button" type="submit">{{ __('daily_report.filter_apply') }}</button></noscript>
        <a href="{{ route('bundle.daily-report.index') }}">{{ __('daily_report.filter_reset') }}</a>
    </form>

    @if (count($reglables) > 0)
        <p>
            @foreach ($reglables as $id => $nom)
                <a href="{{ route('bundle.daily-report.settings', ['store' => $id, 'retour' => $retour]) }}">{{ __('daily_report.btn_settings') }} : {{ $nom }}</a>@if (! $loop->last) · @endif
            @endforeach
        </p>
    @endif

    @if (count($rapports) > 0)
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">{{ __('daily_report.col_date') }}</th>
                    <th scope="col">{{ __('daily_report.col_store') }}</th>
                    <th scope="col">{{ __('daily_report.col_author') }}</th>
                    <th scope="col">{{ __('daily_report.col_sales') }}</th>
                    <th scope="col">{{ __('daily_report.col_customers') }}</th>
                    <th scope="col">{{ __('daily_report.col_labor') }}</th>
                    <th scope="col">{{ __('daily_report.col_waste') }}</th>
                    <th scope="col">{{ __('daily_report.col_status') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rapports as $rapport)
                    <tr>
                        {{-- L'adresse de cette liste (filtres compris) suit le lien : la fiche y ramène. --}}
                        <td><a href="{{ route('bundle.daily-report.show', ['rapport' => $rapport->id, 'retour' => $retour]) }}">{{ $rapport->report_date }}</a></td>
                        <td>{{ $rapport->magasin }}</td>
                        <td>{{ $rapport->auteur }}</td>
                        <td>{{ \Kintai\Bundles\DailyReport\Montants::affichage((int) $rapport->sales_cents) }}</td>
                        <td>{{ $rapport->customer_count }}</td>
                        <td>{{ \Kintai\Bundles\DailyReport\Montants::affichage((int) $rapport->labor_cost_cents) }}</td>
                        <td>{{ \Kintai\Bundles\DailyReport\Montants::affichage((int) $rapport->waste_cents) }}</td>
                        <td>{{ __('daily_report.status_'.$rapport->status) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p>{{ __('daily_report.none') }}</p>
    @endif

    <script nonce="{{ csp_nonce() }}">
        document.querySelectorAll('form[data-filtre-auto]').forEach(function (formulaire) {
            formulaire.addEventListener('change', function () { formulaire.submit(); });
        });
    </script>
@endcomponent
