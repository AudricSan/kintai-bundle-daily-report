@php($creation = $mode === 'create')
@php($titre = $creation ? __('daily_report.new_title') : __('daily_report.edit_title', ['date' => $rapport->report_date]))
@component('layouts.app', ['titre' => $titre])
    <h1>{{ $titre }}</h1>

    @if ($errors->any())
        <ul role="alert">
            @foreach ($errors->all() as $erreur)
                <li>{{ $erreur }}</li>
            @endforeach
        </ul>
    @endif

    @if ($magasins === [])
        <p>{{ __('daily_report.no_store') }}</p>
    @else
        <form method="post" action="{{ $creation ? route('bundle.daily-report.store') : route('bundle.daily-report.update', $rapport->id) }}">
            @csrf
            <input type="hidden" name="retour" value="{{ $retour }}">

            @if ($creation)
                <label for="dr-magasin">{{ __('daily_report.field_store') }}</label>
                <select id="dr-magasin" name="store_id" required>
                    @foreach ($magasins as $id => $nom)
                        <option value="{{ $id }}" @selected((string) old('store_id', $store_id) === (string) $id)>{{ $nom }}</option>
                    @endforeach
                </select>

                <label for="dr-date">{{ __('daily_report.field_date') }}</label>
                <input id="dr-date" type="date" name="report_date" value="{{ old('report_date', gmdate('Y-m-d')) }}" required>
            @else
                <p><strong>{{ $magasins[$store_id] }}</strong> : {{ $rapport->report_date }}</p>
            @endif

            @php($valeur = fn (string $champ, ?int $centimes) => old($champ, $centimes === null ? '' : \Kintai\Bundles\DailyReport\Montants::saisie($centimes)))

            <label for="dr-ventes">{{ __('daily_report.field_sales') }}</label>
            <input id="dr-ventes" type="text" inputmode="decimal" name="sales_total" value="{{ $valeur('sales_total', $rapport?->sales_cents) }}">

            <label for="dr-clients">{{ __('daily_report.field_customers') }}</label>
            <input id="dr-clients" type="number" min="0" name="customer_count" value="{{ old('customer_count', $rapport?->customer_count) }}">

            <label for="dr-personnel">{{ __('daily_report.field_labor') }}</label>
            <input id="dr-personnel" type="text" inputmode="decimal" name="labor_cost" value="{{ $valeur('labor_cost', $rapport?->labor_cost_cents) }}">

            <label for="dr-pertes">{{ __('daily_report.field_waste') }}</label>
            <input id="dr-pertes" type="text" inputmode="decimal" name="waste_total" value="{{ $valeur('waste_total', $rapport?->waste_cents) }}">
            <small>{{ __('daily_report.field_amount_hint') }}</small>

            <label for="dr-notes">{{ __('daily_report.field_notes') }}</label>
            <textarea id="dr-notes" name="notes" rows="4" maxlength="2000">{{ old('notes', $rapport?->notes) }}</textarea>
            <small>{{ __('daily_report.field_notes_hint') }}</small>

            <button class="button" type="submit">{{ $creation ? __('daily_report.btn_create') : __('daily_report.btn_save') }}</button>
        </form>
    @endif

    {{-- Création : retour à la liste d'origine ; modification : retour à la fiche (qui garde la liste d'origine). --}}
    <p><a href="{{ $creation ? $retour : route('bundle.daily-report.show', ['rapport' => $rapport->id, 'retour' => $retour]) }}">{{ __('daily_report.back') }}</a></p>
@endcomponent
