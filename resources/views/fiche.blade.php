@component('layouts.app', ['titre' => __('daily_report.show_title', ['date' => $rapport->report_date])])
    <h1>{{ __('daily_report.show_title', ['date' => $rapport->report_date]) }} : {{ $rapport->magasin }}</h1>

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

    @if ($rapport->status === 'draft' && $rapport->return_reason)
        <p role="note">{{ __('daily_report.returned_banner', ['reason' => $rapport->return_reason]) }}</p>
    @elseif ($rapport->status !== 'validated' && $rapport->returned_at)
        <p role="note">{{ __('daily_report.was_returned') }}</p>
    @endif

    <dl>
        <dt>{{ __('daily_report.col_status') }}</dt>
        <dd>{{ __('daily_report.status_'.$rapport->status) }}</dd>
        <dt>{{ __('daily_report.label_author') }}</dt>
        <dd>{{ $rapport->auteur }}</dd>
        <dt>{{ __('daily_report.field_sales') }}</dt>
        <dd>{{ \Kintai\Bundles\DailyReport\Montants::affichage((int) $rapport->sales_cents) }}</dd>
        <dt>{{ __('daily_report.field_customers') }}</dt>
        <dd>{{ $rapport->customer_count }}</dd>
        <dt>{{ __('daily_report.field_labor') }}</dt>
        <dd>{{ \Kintai\Bundles\DailyReport\Montants::affichage((int) $rapport->labor_cost_cents) }}</dd>
        <dt>{{ __('daily_report.field_waste') }}</dt>
        <dd>{{ \Kintai\Bundles\DailyReport\Montants::affichage((int) $rapport->waste_cents) }}</dd>
        @if ($rapport->notes)
            <dt>{{ __('daily_report.field_notes') }}</dt>
            <dd>{!! nl2br(e($rapport->notes)) !!}</dd>
        @endif
        @if ($rapport->submitted_at)
            <dt>{{ __('daily_report.label_submitted_at') }}</dt>
            <dd>{{ $rapport->submitted_at }} UTC</dd>
        @endif
        @if ($rapport->validated_at)
            <dt>{{ __('daily_report.label_validated_at') }}</dt>
            <dd>{{ $rapport->validated_at }} UTC</dd>
            <dt>{{ __('daily_report.label_validated_by') }}</dt>
            <dd>{{ $rapport->validated_by === null ? __('daily_report.validated_auto') : ($rapport->validateur ?? '#'.$rapport->validated_by) }}</dd>
        @endif
    </dl>

    <p>
        @if ($actions['modifier'])
            <a class="button" href="{{ route('bundle.daily-report.edit', ['rapport' => $rapport->id, 'retour' => $retour]) }}">{{ __('daily_report.btn_edit') }}</a>
        @endif
    </p>

    {{-- Chaque action renvoie la liste d'origine (champ caché) pour que le bouton retour reste fidèle après l'action. --}}
    @if ($actions['soumettre'])
        <form method="post" action="{{ route('bundle.daily-report.submit', $rapport->id) }}" data-confirm="{{ __('daily_report.confirm_submit') }}">
            @csrf
            <input type="hidden" name="retour" value="{{ $retour }}">
            <button class="button" type="submit">{{ __('daily_report.btn_submit') }}</button>
        </form>
    @endif

    @if ($actions['valider'])
        <form method="post" action="{{ route('bundle.daily-report.validate', $rapport->id) }}" data-confirm="{{ __('daily_report.confirm_validate') }}">
            @csrf
            <input type="hidden" name="retour" value="{{ $retour }}">
            <button class="button" type="submit">{{ __('daily_report.btn_validate') }}</button>
        </form>
    @endif

    @if ($actions['renvoyer'])
        <form method="post" action="{{ route('bundle.daily-report.return', $rapport->id) }}">
            @csrf
            <input type="hidden" name="retour" value="{{ $retour }}">
            <label for="dr-motif">{{ __('daily_report.field_reason') }}</label>
            <textarea id="dr-motif" name="motif" rows="3" maxlength="500" required>{{ old('motif') }}</textarea>
            <small>{{ __('daily_report.return_hint') }}</small>
            <button class="button" type="submit">{{ __('daily_report.btn_return') }}</button>
        </form>
    @endif

    @if ($actions['supprimer'])
        <form method="post" action="{{ route('bundle.daily-report.destroy', $rapport->id) }}" data-confirm="{{ __('daily_report.confirm_delete') }}">
            @csrf
            <input type="hidden" name="retour" value="{{ $retour }}">
            <button class="button" type="submit">{{ __('daily_report.btn_delete') }}</button>
        </form>
    @endif

    <p><a href="{{ $retour }}">{{ __('daily_report.back') }}</a></p>

    <script nonce="{{ csp_nonce() }}">
        document.querySelectorAll('form[data-confirm]').forEach(function (formulaire) {
            formulaire.addEventListener('submit', function (evenement) {
                if (! window.confirm(formulaire.getAttribute('data-confirm'))) { evenement.preventDefault(); }
            });
        });
    </script>
@endcomponent
