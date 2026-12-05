@extends('layouts.app')

@section('title', 'Paramètres de la crèche')
@section('page_title', 'Paramètres de la crèche')

@section('content')
<div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    @if(session('success'))
    <div class="bg-green-100 border-l-4 border-green-500 text-green-700 px-6 py-4 rounded-lg">{{ session('success') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-100 border-l-4 border-red-500 text-red-700 px-6 py-4 rounded-lg">
        <ul class="list-disc pl-5">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
    @endif

    <form action="{{ route('app.creche.settings.update') }}" method="POST" class="space-y-6">
        @csrf
        @method('PUT')

        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6 space-y-4">
            <h2 class="text-lg font-semibold text-gray-800">👶 Groupes d'âge</h2>
            <p class="text-sm text-gray-600">Niveaux proposés à la création d'un groupe de crèche (Paramètres › Classes), un par ligne.</p>
            <textarea name="levels" rows="6" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent font-mono text-sm">{{ $levels }}</textarea>
            @if($levelsInUse)
            <p class="text-xs text-gray-500">
                Niveaux portés par vos groupes actuels : <strong>{{ implode(', ', $levelsInUse) }}</strong>.
                Retirer un niveau de la liste ne modifie pas ces groupes.
            </p>
            @endif
        </div>

        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6 space-y-4">
            <h2 class="text-lg font-semibold text-gray-800">🕖 Horaires</h2>
            <p class="text-sm text-gray-600">Horaires par défaut de la crèche. Un groupe peut avoir ses propres horaires (fiche du groupe). L'heure de fermeture sert à repérer les récupérations tardives.</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Ouverture *</label>
                    <input type="time" name="opening_time" value="{{ $openingTime }}" required class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Fermeture *</label>
                    <input type="time" name="closing_time" value="{{ $closingTime }}" required class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6 space-y-2">
            <h2 class="text-lg font-semibold text-gray-800">👥 Capacité des groupes</h2>
            <label class="flex items-start gap-3">
                <input type="hidden" name="enforce_capacity" value="0">
                <input type="checkbox" name="enforce_capacity" value="1" {{ $enforceCapacity ? 'checked' : '' }} class="mt-1 rounded border-gray-300 text-primary focus:ring-primary">
                <span class="text-sm text-gray-700">
                    Refuser l'inscription d'un enfant dans un groupe complet
                    <span class="block text-xs text-gray-500">La capacité se règle sur chaque groupe. Sans cette option, elle reste indicative.</span>
                </span>
            </label>
        </div>

        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6 space-y-4">
            <h2 class="text-lg font-semibold text-gray-800">📒 Journal quotidien</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Catégories d'activités (une par ligne)</label>
                    <textarea name="activity_categories" rows="8" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm">{{ $activityCategories }}</textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Soins d'hygiène (un par ligne)</label>
                    <textarea name="hygiene_types" rows="8" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm">{{ $hygieneTypes }}</textarea>
                </div>
            </div>
            <p class="text-sm text-gray-600">Repères de la liste « À faire » des auxiliaires :</p>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Repas à renseigner après</label>
                    <input type="time" name="meal_time" value="{{ $mealTime }}" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Goûter à renseigner après</label>
                    <input type="time" name="snack_time" value="{{ $snackTime }}" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Change à prévoir toutes les (heures)</label>
                    <input type="number" name="diaper_interval_hours" value="{{ $diaperInterval }}" min="1" max="8" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6 space-y-4">
            <h2 class="text-lg font-semibold text-gray-800">⚠️ Incidents et 🌱 développement</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Domaines du suivi du développement (un par ligne)</label>
                    <textarea name="development_domains" rows="7" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm">{{ $developmentDomains }}</textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Incidents visibles par les parents</label>
                    <select name="incidents_parent_visibility" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                        <option value="validated" {{ $incidentsVisibility === 'validated' ? 'selected' : '' }}>Oui, une fois validés par la responsable</option>
                        <option value="none" {{ $incidentsVisibility === 'none' ? 'selected' : '' }}>Non, communication directe par la direction</option>
                    </select>
                    <p class="text-xs text-gray-500 mt-1">S'appliquera à l'espace parent.</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6 space-y-4">
            <h2 class="text-lg font-semibold text-gray-800">🧺 Fournitures apportées par les parents</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Fournitures proposées (une par ligne)</label>
                    <textarea name="supply_items" rows="7" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm">{{ $supplyItems }}</textarea>
                </div>
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Seuil d'alerte par défaut</label>
                        <input type="number" name="supply_default_threshold" value="{{ $supplyThreshold }}" min="0" max="1000" class="w-32 px-4 py-2 border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Fourniture décomptée à chaque change</label>
                        <input type="text" name="diaper_supply_item" value="{{ $diaperSupplyItem }}" maxlength="50" placeholder="Ex : Couches (vide = aucun décompte)" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                    </div>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6 space-y-3">
            <h2 class="text-lg font-semibold text-gray-800">🚸 Retrait de l'enfant</h2>
            <input type="hidden" name="pickup_form" value="1">
            <label class="flex items-start gap-3">
                <input type="checkbox" name="qr_enabled" value="1" {{ $qrEnabled ? 'checked' : '' }} class="mt-1 rounded border-gray-300 text-primary focus:ring-primary">
                <span class="text-sm text-gray-700">QR codes de retrait
                    <span class="block text-xs text-gray-500">Chaque famille peut recevoir un QR (dans son espace parent ou imprimé) à présenter au départ. Le QR ne contient aucune donnée personnelle ; la personne doit toujours figurer dans la liste des personnes autorisées.</span>
                </span>
            </label>
            <div class="pl-7">
                <label class="block text-sm font-medium text-gray-700 mb-1">Validité d'un QR (jours)</label>
                <input type="number" name="qr_validity_days" value="{{ $qrValidityDays }}" min="1" max="1095" class="w-40 px-4 py-2 border border-gray-300 rounded-lg">
            </div>
            <label class="flex items-start gap-3">
                <input type="checkbox" name="require_identity_check" value="1" {{ $requireIdentityCheck ? 'checked' : '' }} class="mt-1 rounded border-gray-300 text-primary focus:ring-primary">
                <span class="text-sm text-gray-700">Vérification d'identité obligatoire au départ
                    <span class="block text-xs text-gray-500">L'auxiliaire doit confirmer avoir vérifié l'identité (photo de la personne ou pièce d'identité), sauf si un QR valide vient d'être scanné.</span>
                </span>
            </label>
        </div>

        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6 space-y-3">
            <h2 class="text-lg font-semibold text-gray-800">⏰ Retards et garde prolongée</h2>
            <input type="hidden" name="late_pickup_form" value="1">
            <p class="text-sm text-gray-600">Un départ après l'heure de fermeture du groupe est toujours signalé. Il peut aussi être facturé via un extra « garde prolongée » (tarif à la minute, Extras › Catalogue) auquel l'enfant est abonné.</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">En cas de retard</label>
                    <select name="late_pickup_action" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                        @foreach($lateActions as $key => $label)
                        <option value="{{ $key }}" {{ $lateAction === $key ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Extra « garde prolongée »</label>
                    <select name="late_pickup_extra_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                        <option value="">— Aucun —</option>
                        @foreach($extras as $extra)
                        <option value="{{ $extra->id }}" {{ $lateExtraId === $extra->id ? 'selected' : '' }}>
                            {{ $extra->name }}{{ $extra->overage_rate_per_minute ? ' — '.number_format((float) $extra->overage_rate_per_minute, 0, ',', ' ').' FCFA/min' : ' (sans tarif de dépassement)' }}
                        </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6 space-y-4">
            <h2 class="text-lg font-semibold text-gray-800">🤖 Tâches automatiques</h2>
            <input type="hidden" name="automation_form" value="1">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Jours d'ouverture</label>
                <div class="flex flex-wrap gap-3 text-sm">
                    @foreach([1 => 'Lun', 2 => 'Mar', 3 => 'Mer', 4 => 'Jeu', 5 => 'Ven', 6 => 'Sam', 7 => 'Dim'] as $day => $label)
                    <label class="flex items-center gap-1"><input type="checkbox" name="open_days[]" value="{{ $day }}" {{ in_array($day, $openDays, true) ? 'checked' : '' }} class="rounded border-gray-300 text-primary"> {{ $label }}</label>
                    @endforeach
                </div>
                <p class="text-xs text-gray-500 mt-1">Aucun rappel ni carnet automatique les jours de fermeture.</p>
            </div>
            <label class="flex items-start gap-3">
                <input type="checkbox" name="auto_summary" value="1" {{ $autoSummary ? 'checked' : '' }} class="mt-1 rounded border-gray-300 text-primary focus:ring-primary">
                <span class="text-sm text-gray-700">Publier automatiquement le carnet du jour
                    <span class="block text-xs text-gray-500">À l'heure choisie, pour chaque enfant venu dont le carnet n'a pas été publié : message rédigé à partir de la journée saisie (repas, sieste, activités), sans humeur.</span>
                </span>
            </label>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Heure du carnet automatique</label>
                    <input type="time" name="summary_time" value="{{ $summaryTime }}" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Alerte retard après la fermeture (min, 0 = jamais)</label>
                    <input type="number" name="late_alert_minutes" value="{{ $lateAlertMinutes }}" min="0" max="240" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Rappel « pas encore arrivé » à (vide = jamais)</label>
                    <input type="time" name="absence_reminder_time" value="{{ $absenceReminderTime }}" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                </div>
            </div>
            <p class="text-xs text-gray-500">L'alerte de retard et le rappel d'absence partent par SMS si les cases « Heure de sortie dépassée » et « Enfant attendu pas encore arrivé » sont cochées ci-dessous.</p>
        </div>

        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6 space-y-3">
            <h2 class="text-lg font-semibold text-gray-800">📱 Notifications SMS aux parents</h2>
            <input type="hidden" name="notifications_form" value="1">
            @unless($smsEnabled)
            <p class="text-sm bg-yellow-50 border border-yellow-200 text-yellow-800 rounded-lg px-3 py-2">
                Les SMS sont désactivés pour votre école : aucune notification ne partira tant qu'ils ne sont pas activés dans
                @can('settings.manage')<a href="{{ route('app.settings.sms') }}" class="underline font-semibold">Configuration SMS</a>@else la configuration SMS (Paramètres, réservée au directeur)@endcan.
            </p>
            @endunless
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                @foreach($notifyEvents as $event => $config)
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="notify_{{ $event }}" value="1" {{ $config['checked'] ? 'checked' : '' }} class="rounded border-gray-300 text-primary focus:ring-primary">
                    {{ $config['label'] }}
                </label>
                @endforeach
            </div>
            <p class="text-xs text-gray-500">Chaque SMS est facturé par l'opérateur. Les messages ne mentionnent que le prénom de l'enfant.</p>
        </div>

        <div>
            <button type="submit" class="bg-primary hover:bg-primary-dark text-white px-6 py-3 rounded-lg font-semibold transition">Enregistrer</button>
        </div>
    </form>
</div>
@endsection
