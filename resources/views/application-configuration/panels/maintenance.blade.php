@php
    $configTab = 'maintenance';
    $labels = [
        'revenues' => 'Recettes',
        'expenses' => 'Dépenses',
        'expense_funding_sources' => 'Sources de financement',
        'caisse_mouvements' => 'Mouvements de caisse',
        'financial_reports' => 'Rapports financiers',
        'events' => 'Événements',
        'groups' => 'Groupes',
        'sacraments' => 'Sacrements',
        'members' => 'Membres',
        'inventories' => 'Inventaire (ancien)',
        'inventaire_magasin' => 'Inventaire magasin',
        'inventaire_patrimoine' => 'Inventaire patrimoine',
    ];
@endphp
<div class="application-config-panel space-y-4" data-config-tab="{{ $configTab }}">
    <div class="adventiste-card-pro-static p-6 sm:p-8 max-w-3xl border-t-4 border-t-rose-500">
        <h2 class="text-lg font-semibold text-slate-900 dark:text-white mb-2">Vider les écritures métier</h2>
        <p class="text-sm text-slate-600 dark:text-slate-400 leading-relaxed mb-4">
            Cette action supprime les recettes, dépenses, mouvements de caisse, rapports, membres, sacrements, événements, groupes et inventaires.
            Elle conserve les <strong class="font-medium text-slate-800 dark:text-slate-200">utilisateurs</strong>,
            <strong class="font-medium text-slate-800 dark:text-slate-200">rôles</strong>,
            <strong class="font-medium text-slate-800 dark:text-slate-200">paroisses</strong>,
            <strong class="font-medium text-slate-800 dark:text-slate-200">caisses</strong>
            et les <strong class="font-medium text-slate-800 dark:text-slate-200">catégories / types de recettes et dépenses</strong>.
        </p>
        <p class="text-sm text-rose-700 dark:text-rose-300 font-medium mb-6">
            Irréversible. Utilisez-la uniquement pour repartir d’une base de travail vide.
        </p>

        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 mb-6">
            @foreach ($labels as $key => $label)
                <div class="rounded-lg border border-slate-200 dark:border-slate-600 bg-slate-50/80 dark:bg-slate-800/50 px-3 py-2">
                    <p class="text-xs text-slate-500 dark:text-slate-400 m-0">{{ $label }}</p>
                    <p class="text-lg font-semibold tabular-nums text-slate-900 dark:text-white m-0">{{ $preview[$key] ?? 0 }}</p>
                </div>
            @endforeach
        </div>

        <p class="text-sm text-slate-500 dark:text-slate-400 mb-6">
            Conservé actuellement :
            {{ $retained['users'] }} utilisateur(s),
            {{ $retained['caisses'] }} caisse(s),
            {{ $retained['revenue_categories'] }} catégorie(s) de recettes,
            {{ $retained['revenue_types'] }} type(s) de recettes.
        </p>

        <form
            method="POST"
            action="{{ route('application-configuration.reset-data') }}"
            class="space-y-4"
            data-reset-form
        >
            @csrf

            <div>
                <label for="reset_paroisse_id" class="block text-sm font-medium text-slate-700 dark:text-slate-200 mb-1">Périmètre</label>
                <select
                    id="reset_paroisse_id"
                    name="paroisse_id"
                    class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-900 dark:text-slate-100"
                >
                    @php
                        $selectedParoisseId = old('paroisse_id');
                    @endphp
                    <option value="" @selected($selectedParoisseId === null || $selectedParoisseId === '')>Toutes les paroisses</option>
                    @foreach ($paroisses as $paroisse)
                        <option value="{{ $paroisse->id }}" @selected((string) $selectedParoisseId === (string) $paroisse->id)>{{ $paroisse->nom }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="reset_password" class="block text-sm font-medium text-slate-700 dark:text-slate-200 mb-1">Votre mot de passe</label>
                <input
                    id="reset_password"
                    type="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm @error('password') border-rose-500 @enderror"
                >
                @error('password')
                    <p class="text-sm text-rose-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="reset_confirmation" class="block text-sm font-medium text-slate-700 dark:text-slate-200 mb-1">
                    Tapez <span class="font-mono font-semibold">{{ \App\Services\DatabaseResetService::CONFIRMATION_PHRASE }}</span> pour confirmer
                </label>
                <input
                    id="reset_confirmation"
                    type="text"
                    name="confirmation"
                    required
                    autocomplete="off"
                    class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm font-mono @error('confirmation') border-rose-500 @enderror"
                >
                @error('confirmation')
                    <p class="text-sm text-rose-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <p class="text-xs text-slate-500 dark:text-slate-400">
                Les compteurs ci-dessus portent sur toutes les paroisses. Si vous en choisissez une, seules ses écritures seront supprimées.
            </p>

            <div class="pt-2">
                <button
                    type="submit"
                    class="adventiste-btn-danger"
                    style="background-color:#dc2626;color:#fff;border-color:#dc2626;"
                    data-reset-submit
                >
                    Vider les écritures
                </button>
            </div>
        </form>
    </div>
</div>
