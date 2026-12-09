@extends('layouts.app')

@section('title', 'Caisse')
@section('page_title', 'Caisse')

@php
    $fcfa = fn ($v) => number_format((float) $v, 0, ',', ' ').' FCFA';
    $methods = \App\Models\CashSession::METHODS;
@endphp

@section('content')
<div class="max-w-6xl mx-auto">

    @if(session('success'))
        <div class="bg-accent text-white px-6 py-4 rounded-lg mb-6">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="bg-danger text-white px-6 py-4 rounded-lg mb-6">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="bg-red-100 border-l-4 border-red-500 text-red-700 px-4 py-3 rounded mb-6">
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">Caisse</h1>
            <p class="text-gray-600 mt-1">Caisse commune de l'école, tenue par journée : la caisse du jour doit être ouverte pour encaisser les paiements de scolarité.</p>
        </div>
        @can('payments.manage')
            @if($current && ! $current->isStale())
                <a href="{{ route('app.payments.create') }}" class="bg-primary hover:bg-primary-dark text-white px-6 py-3 rounded-lg font-semibold transition text-center">💰 Nouveau paiement</a>
            @endif
        @endcan
    </div>

    @if($current)
        {{-- Caisse ouverte (celle du jour, ou celle d'une journée passée restée ouverte) --}}
        @php $stale = $current->isStale(); @endphp
        @if($stale)
            <div class="bg-orange-50 border-l-4 border-orange-500 text-orange-900 px-4 py-4 rounded mb-6" role="alert">
                <p class="font-bold">⚠️ La caisse du {{ $current->opened_at->format('d/m/Y') }} n'a pas été clôturée</p>
                <p class="text-sm mt-1">Elle n'encaisse plus aucun paiement. Clôturez-la avec le comptage ci-dessous, puis ouvrez la caisse du jour.</p>
            </div>
        @endif
        <div class="bg-white rounded-lg shadow p-6 mb-6 border-l-4 {{ $stale ? 'border-orange-500' : 'border-green-500' }}">
            <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-6">
                <div>
                    @if($stale)
                        <p class="text-sm font-semibold text-orange-700">🟠 Caisse du {{ $current->opened_at->format('d/m/Y') }} à clôturer</p>
                    @else
                        <p class="text-sm font-semibold text-green-700">🟢 Caisse du jour ouverte — {{ $current->opened_at->format('d/m/Y') }}</p>
                    @endif
                    <p class="text-sm text-gray-600 mt-1">
                        Ouverte à {{ $current->opened_at->format('H:i') }}
                        par {{ trim(($current->openedBy->first_name ?? '').' '.($current->openedBy->last_name ?? '')) ?: ($current->openedBy->name ?? '—') }}
                    </p>
                    <p class="text-sm text-gray-600">Solde initial : <strong>{{ $fcfa($current->opening_float) }}</strong></p>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 flex-1 lg:max-w-2xl">
                    @foreach($methods as $key => $label)
                        <div class="bg-gray-50 rounded-lg p-3">
                            <p class="text-xs text-gray-500">{{ $label }}</p>
                            <p class="text-lg font-bold text-gray-800 whitespace-nowrap">{{ $fcfa($totals[$key] ?? 0) }}</p>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="mt-4 bg-blue-50 rounded-lg p-4 text-sm text-blue-900">
                Espèces attendues dans la caisse (solde initial + encaissements en espèces) :
                <strong class="whitespace-nowrap">{{ $fcfa($current->expectedCash()) }}</strong>
            </div>

            @can('cash.manage')
                <form action="{{ route('app.cash.close', $current) }}" method="POST" class="mt-6 border-t border-gray-200 pt-6 grid grid-cols-1 md:grid-cols-3 gap-4 items-end"
                      onsubmit="return confirm('Clôturer la caisse du {{ $current->opened_at->format('d/m/Y') }} ? Plus aucun paiement ne pourra être encaissé tant que la caisse du jour n\'est pas ouverte.');">
                    @csrf
                    <div>
                        <label for="counted_cash" class="block text-sm font-semibold text-gray-700 mb-1.5">Espèces comptées (FCFA) *</label>
                        <input type="number" name="counted_cash" id="counted_cash" min="0" step="1" required value="{{ old('counted_cash') }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-lg text-base focus:ring-2 focus:ring-primary">
                    </div>
                    <div>
                        <label for="closing_notes" class="block text-sm font-semibold text-gray-700 mb-1.5">Observation</label>
                        <input type="text" name="closing_notes" id="closing_notes" maxlength="1000" value="{{ old('closing_notes') }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-lg text-base focus:ring-2 focus:ring-primary">
                    </div>
                    <button type="submit" class="bg-gray-800 hover:bg-gray-900 text-white px-6 py-3 rounded-lg font-semibold transition">🔒 Clôturer la caisse</button>
                </form>
            @endcan
        </div>

        <div class="bg-white rounded-lg shadow overflow-hidden mb-8">
            <h2 class="px-6 py-4 font-semibold text-gray-800 border-b">Derniers encaissements de la journée du {{ $current->opened_at->format('d/m/Y') }}</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="text-left py-2 px-4 text-gray-600">Heure</th>
                            <th class="text-left py-2 px-4 text-gray-600">Élève</th>
                            <th class="text-left py-2 px-4 text-gray-600">Mode</th>
                            <th class="text-right py-2 px-4 text-gray-600">Montant</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentPayments as $payment)
                            <tr class="border-t">
                                <td class="py-2 px-4 whitespace-nowrap">{{ $payment->created_at->format('H:i') }}</td>
                                <td class="py-2 px-4"><span class="{{ $payment?->enrollment?->student?->gender_class }}">{{ $payment->enrollment?->student?->last_name }} {{ $payment->enrollment?->student?->first_name }}</span></td>
                                <td class="py-2 px-4">{{ $methods[$payment->payment_method] ?? $payment->payment_method }}</td>
                                <td class="py-2 px-4 text-right font-semibold whitespace-nowrap">{{ $fcfa($payment->amount) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-6 text-center text-gray-500">Aucun encaissement pour l'instant.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @else
        {{-- Caisse fermée --}}
        <div class="bg-white rounded-lg shadow p-6 mb-8 border-l-4 border-red-500">
            <p class="text-sm font-semibold text-red-700">🔴 Caisse du jour {{ $closedToday ? 'clôturée' : 'fermée' }} — {{ now()->format('d/m/Y') }}</p>
            @if($closedToday)
                <p class="text-sm text-gray-600 mt-1">La caisse d'aujourd'hui a été clôturée à {{ $closedToday->closed_at->format('H:i') }}. Il n'y a qu'une caisse par jour : pour encaisser encore aujourd'hui, rouvrez-la (le comptage sera à refaire à la clôture).</p>
            @else
                <p class="text-sm text-gray-600 mt-1">Aucun paiement de scolarité ne peut être enregistré tant que la caisse du jour n'est pas ouverte.</p>
            @endif

            @can('cash.manage')
                <form action="{{ route('app.cash.open') }}" method="POST" class="mt-6 flex flex-col sm:flex-row sm:items-start gap-4">
                    @csrf
                    @if($closedToday)
                        <button type="submit" class="bg-green-600 hover:bg-green-700 text-white px-6 py-3 rounded-lg font-semibold transition">🔓 Rouvrir la caisse du jour</button>
                    @else
                    <div>
                        <label for="opening_float" class="block text-sm font-semibold text-gray-700 mb-1.5">Solde initial (FCFA)</label>
                        <input type="number" name="opening_float" id="opening_float" min="0" step="1" value="{{ old('opening_float', (int) round((float) ($previous->counted_cash ?? 0))) }}"
                               class="w-full sm:w-56 px-4 py-2.5 border border-gray-300 rounded-lg text-base focus:ring-2 focus:ring-primary">
                        <p class="text-xs text-gray-500 mt-1.5">
                            @if($previous)
                                Espèces comptées à la clôture du {{ $previous->opened_at->format('d/m/Y') }} : <strong class="whitespace-nowrap">{{ $fcfa($previous->counted_cash) }}</strong>. Corrigez si le tiroir contient un autre montant.
                            @else
                                Espèces présentes dans le tiroir à l'ouverture.
                            @endif
                        </p>
                    </div>
                    <button type="submit" class="bg-green-600 hover:bg-green-700 text-white px-6 py-3 rounded-lg font-semibold transition sm:mt-7">🔓 Ouvrir la caisse du jour</button>
                    @endif
                </form>
            @else
                <p class="text-sm text-gray-600 mt-3">Demandez à un responsable de l'ouvrir.</p>
            @endcan
        </div>
    @endif

    <div class="bg-white rounded-lg shadow overflow-hidden">
        <h2 class="px-6 py-4 font-semibold text-gray-800 border-b">Historique des journées de caisse</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="text-left py-2 px-4 text-gray-600">Journée</th>
                        <th class="text-left py-2 px-4 text-gray-600">Ouverture</th>
                        <th class="text-left py-2 px-4 text-gray-600">Clôture</th>
                        <th class="text-right py-2 px-4 text-gray-600">Solde initial</th>
                        <th class="text-right py-2 px-4 text-gray-600">Paiements</th>
                        <th class="text-right py-2 px-4 text-gray-600">Total encaissé</th>
                        <th class="text-right py-2 px-4 text-gray-600">Espèces attendues</th>
                        <th class="text-right py-2 px-4 text-gray-600">Comptées</th>
                        <th class="text-right py-2 px-4 text-gray-600">Écart</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($history as $session)
                        @php $diff = $session->difference(); @endphp
                        <tr class="border-t align-top">
                            <td class="py-2 px-4 whitespace-nowrap font-semibold">{{ $session->opened_at->format('d/m/Y') }}</td>
                            <td class="py-2 px-4 whitespace-nowrap">{{ $session->opened_at->format('H:i') }}<span class="block text-xs text-gray-500">{{ $session->openedBy->first_name ?? '' }} {{ $session->openedBy->last_name ?? '' }}</span></td>
                            <td class="py-2 px-4 whitespace-nowrap">{{ $session->closed_at->isSameDay($session->opened_at) ? $session->closed_at->format('H:i') : $session->closed_at->format('d/m/Y H:i') }}<span class="block text-xs text-gray-500">{{ $session->closedBy->first_name ?? '' }} {{ $session->closedBy->last_name ?? '' }}</span>
                                @if($session->closing_notes)<span class="block text-xs text-gray-600 italic">{{ $session->closing_notes }}</span>@endif
                            </td>
                            <td class="py-2 px-4 text-right whitespace-nowrap">{{ $fcfa($session->opening_float) }}</td>
                            <td class="py-2 px-4 text-right">{{ $session->payments_count }}</td>
                            <td class="py-2 px-4 text-right whitespace-nowrap">{{ $fcfa($session->payments_sum_amount ?? 0) }}</td>
                            <td class="py-2 px-4 text-right whitespace-nowrap">{{ $fcfa($session->expected_cash) }}</td>
                            <td class="py-2 px-4 text-right whitespace-nowrap">{{ $fcfa($session->counted_cash) }}</td>
                            <td class="py-2 px-4 text-right whitespace-nowrap font-semibold {{ $diff == 0 ? 'text-green-700' : 'text-red-600' }}">
                                {{ $diff > 0 ? '+' : '' }}{{ $fcfa($diff) }}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-6 text-center text-gray-500">Aucune journée clôturée.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-6 py-4">{{ $history->links() }}</div>
    </div>
</div>
@endsection
