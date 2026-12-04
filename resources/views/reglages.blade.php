@component('layouts.app', ['titre' => __('daily_report.settings_title', ['store' => $magasin])])
    <h1>{{ __('daily_report.settings_title', ['store' => $magasin]) }}</h1>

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

    <form method="post" action="{{ route('bundle.daily-report.settings.save', $store_id) }}">
        @csrf
        <input type="hidden" name="retour" value="{{ $retour }}">

        <label for="dr-actif">
            <input id="dr-actif" type="checkbox" name="actif" value="1" @checked(old('actif', $reglages['actif']))>
            {{ __('daily_report.settings_active') }}
        </label>
        <small>{{ __('daily_report.settings_active_hint') }}</small>

        <label for="dr-auto">{{ __('daily_report.settings_auto_time') }}</label>
        <input id="dr-auto" type="time" name="heure_validation_auto" value="{{ old('heure_validation_auto', $reglages['heure_validation_auto']) }}">
        <small>{{ __('daily_report.settings_auto_time_hint') }}</small>

        <button class="button" type="submit">{{ __('daily_report.settings_save') }}</button>
    </form>

    <p><a href="{{ $retour }}">{{ __('daily_report.back') }}</a></p>
@endcomponent
