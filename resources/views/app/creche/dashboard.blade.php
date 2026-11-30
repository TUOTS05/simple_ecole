@extends('layouts.app')

@section('title', 'Crèche — aujourd\'hui')
@section('page_title', 'Crèche — aujourd\'hui')

@section('content')
@php
    $tile = 'bg-white rounded-xl shadow-sm border border-gray-100 p-4 text-center';
@endphp
<div class="max-w-6xl mx-auto px-3 sm:px-6 py-4 space-y-5">

    <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-gray-600">{{ now()->translatedFormat('l d F Y') }} · mis à jour à {{ now()->format('H:i') }}</p>
        <div class="flex gap-2 text-sm">
            <a href="{{ route('app.creche.today') }}" class="px-3 py-2 bg-white border border-gray-200 rounded-lg hover:border-primary">Présences du jour</a>
            <a href="{{ route('app.creche.departure.index') }}" class="px-3 py-2 bg-pink-600 hover:bg-pink-700 text-white rounded-lg font-semibold">🚸 Départ enfant</a>
        </div>
    </div>

    @unless($hasGroups)
    <div class="bg-yellow-50 border border-yellow-200 text-yellow-800 rounded-lg px-4 py-3">
        Aucun groupe de crèche n'est encore créé. Créez-en un dans Paramètres › Classes (cycle « Crèche »).
    </div>
    @endunless

    <!-- Chiffres du jour -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        <div class="{{ $tile }}"><div class="text-3xl font-bold text-gray-800">{{ $counts['enrolled'] }}</div><div class="text-sm text-gray-500">inscrits</div></div>
        <div class="{{ $tile }}"><div class="text-3xl font-bold text-green-700">{{ $counts['present'] }}</div><div class="text-sm text-gray-500">présents</div></div>
        <div class="{{ $tile }}"><div class="text-3xl font-bold text-gray-600">{{ $counts['expected'] }}</div><div class="text-sm text-gray-500">attendus</div></div>
        <div class="{{ $tile }}"><div class="text-3xl font-bold text-red-700">{{ $counts['absent'] }}</div><div class="text-sm text-gray-500">absents</div></div>
        <div class="{{ $tile }}"><div class="text-3xl font-bold text-blue-700">{{ $counts['left'] }}</div><div class="text-sm text-gray-500">départs effectués</div></div>
        <div class="{{ $tile }}"><div class="text-3xl font-bold text-gray-800">{{ $occupancyRate !== null ? $occupancyRate.' %' : '—' }}</div><div class="text-sm text-gray-500">taux d'occupation</div></div>
    </div>

    <!-- Alertes -->
    @if($incidents['pending'] || $counts['late_pickups'] || $stillPresent->where('overdue', true)->isNotEmpty() || $unpaidChildren)
    <div class="flex flex-wrap gap-2">
        @if($incidents['pending'])
        <a href="{{ route('app.creche.incidents.index', ['status' => 'declared']) }}" class="px-3 py-2 rounded-lg bg-amber-100 text-amber-900 font-semibold">⚠ {{ $incidents['pending'] }} incident(s) à valider</a>
        @endif
        @if($n = $stillPresent->where('overdue', true)->count())
        <span class="px-3 py-2 rounded-lg bg-red-100 text-red-800 font-semibold">⚠ {{ $n }} enfant(s) encore présent(s) après la fermeture</span>
        @endif
        @if($counts['late_pickups'])
        <span class="px-3 py-2 rounded-lg bg-orange-100 text-orange-800 font-semibold">⏰ {{ $counts['late_pickups'] }} récupération(s) tardive(s)</span>
        @endif
        @if($unpaidChildren)
        <span class="px-3 py-2 rounded-lg bg-gray-100 text-gray-800 font-semibold">💰 {{ $unpaidChildren }} enfant(s) avec une échéance impayée</span>
        @endif
    </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <!-- Groupes -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <h2 class="font-bold text-gray-800 mb-3">Groupes</h2>
            <ul class="space-y-3">
                @foreach($occupancy as $row)
                @php $rate = $row['capacity'] ? min(100, round($row['present'] / $row['capacity'] * 100)) : 0; @endphp
                <li>
                    <div class="flex justify-between text-sm">
                        <a href="{{ route('app.creche.today', ['group' => $row['group']->id]) }}" class="font-medium hover:underline">{{ $row['group']->name }}</a>
                        <span><strong>{{ $row['present'] }}</strong>/{{ $row['capacity'] }} <span class="text-gray-400">· {{ $row['enrolled'] }} inscrits</span></span>
                    </div>
                    <div class="h-2 bg-gray-100 rounded-full mt-1"><div class="h-2 rounded-full {{ $rate >= 100 ? 'bg-red-500' : 'bg-green-500' }}" style="width: {{ $rate }}%"></div></div>
                </li>
                @endforeach
            </ul>
        </div>

        <!-- Journée -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <h2 class="font-bold text-gray-800 mb-3">Activité du jour</h2>
            <dl class="grid grid-cols-2 gap-2 text-sm">
                <div class="flex justify-between"><dt>🍼 Biberons</dt><dd class="font-semibold">{{ $events['bottle'] ?? 0 }}</dd></div>
                <div class="flex justify-between"><dt>🍽️ Repas</dt><dd class="font-semibold">{{ $events['meal'] ?? 0 }}</dd></div>
                <div class="flex justify-between"><dt>🍪 Goûters</dt><dd class="font-semibold">{{ $events['snack'] ?? 0 }}</dd></div>
                <div class="flex justify-between"><dt>😴 Siestes</dt><dd class="font-semibold">{{ $events['sleep'] ?? 0 }}</dd></div>
                <div class="flex justify-between"><dt>🧷 Changes</dt><dd class="font-semibold">{{ $events['diaper'] ?? 0 }}</dd></div>
                <div class="flex justify-between"><dt>🎨 Activités</dt><dd class="font-semibold">{{ $events['activity'] ?? 0 }}</dd></div>
                <div class="flex justify-between"><dt>⚠ Incidents</dt><dd class="font-semibold">{{ $incidents['today'] }}</dd></div>
                <div class="flex justify-between"><dt>⏱ Arrivées tardives</dt><dd class="font-semibold">{{ $counts['late_arrivals'] }}</dd></div>
            </dl>
        </div>

        <!-- Encore présents -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <h2 class="font-bold text-gray-800 mb-3">ENCORE PRÉSENTS ({{ $stillPresent->count() }})</h2>
            @if($stillPresent->isEmpty())
            <p class="text-sm text-gray-500">Aucun enfant présent.</p>
            @else
            <table class="w-full text-sm">
                <thead class="text-gray-500 text-xs uppercase">
                    <tr><th class="text-left py-1">Enfant</th><th class="text-left">Groupe</th><th class="text-left">Arrivée</th><th class="text-left">Accueilli par</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($stillPresent as $row)
                    <tr class="{{ $row['overdue'] ? 'bg-red-50' : '' }}">
                        <td class="py-1.5"><a href="{{ route('app.creche.departure.show', $row['child']) }}" class="hover:underline font-medium">{{ $row['child']->first_name }} {{ $row['child']->last_name }}</a></td>
                        <td>{{ $row['group']?->name }}</td>
                        <td>{{ str_replace(':', 'h', $row['attendance']->checked_in_at?->format('H:i') ?? '') }}</td>
                        <td class="text-gray-500">{{ $row['attendance']->checkedInBy?->full_name }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            @endif
        </div>
    </div>
</div>

<script>
    // Mise à jour automatique toutes les 60 secondes, seulement si l'onglet est visible.
    setInterval(() => { if (document.visibilityState === 'visible') window.location.reload(); }, 60000);
</script>
@endsection
