@extends('layouts.app')

@section('title', 'Fournitures — '.$student->first_name)
@section('page_title', 'Fournitures')

@section('content')
<style>[x-cloak] { display: none !important; }</style>
<div class="max-w-3xl mx-auto px-3 sm:px-6 py-4 space-y-4">

    <div class="flex items-center justify-between text-sm">
        <a href="{{ route('app.creche.children.show', $student) }}" class="text-primary hover:underline">← Dossier crèche</a>
        <a href="{{ route('app.creche.supplies.overview') }}" class="text-primary hover:underline">Toutes les fournitures →</a>
    </div>

    @if(session('success'))
    <div class="bg-green-100 border-l-4 border-green-500 text-green-700 px-4 py-3 rounded-lg">{{ session('success') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-100 border-l-4 border-red-500 text-red-700 px-4 py-3 rounded-lg">
        @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
    </div>
    @endif

    <h1 class="text-xl font-bold text-gray-900">🧺 Fournitures de <span class="{{ $student?->gender_class }}">{{ $student->first_name }} {{ $student->last_name }}</span></h1>

    @forelse($supplies as $supply)
    <div class="bg-white rounded-lg shadow-sm border {{ $supply->isLow() ? 'border-red-300' : 'border-gray-100' }} p-4" x-data="{ panel: null }">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <span class="font-semibold text-gray-900">{{ $supply->item }}</span>
                @if($supply->notes)<span class="text-sm text-gray-500">· {{ $supply->notes }}</span>@endif
            </div>
            <div class="flex items-center gap-2">
                <span class="text-2xl font-bold {{ $supply->isLow() ? 'text-red-600' : 'text-gray-800' }}">{{ $supply->quantity }}</span>
                <span class="text-sm text-gray-500">{{ $supply->unit }}</span>
                @if($supply->isLow())
                <span class="px-2 py-0.5 rounded-full bg-red-100 text-red-800 text-xs font-semibold">À réclamer (seuil {{ $supply->alert_threshold }})</span>
                @endif
            </div>
        </div>

        @if($canWrite)
        <div class="mt-3 flex flex-wrap gap-2 text-sm">
            <button type="button" @click="panel = panel === 'in' ? null : 'in'" class="px-3 py-1.5 bg-green-600 text-white rounded-lg font-semibold">+ Apport des parents</button>
            <button type="button" @click="panel = panel === 'out' ? null : 'out'" class="px-3 py-1.5 border border-gray-300 rounded-lg">− Utilisation</button>
            <button type="button" @click="panel = panel === 'adjust' ? null : 'adjust'" class="px-3 py-1.5 border border-gray-300 rounded-lg">Inventaire</button>
            <button type="button" @click="panel = panel === 'settings' ? null : 'settings'" class="px-3 py-1.5 text-gray-600 hover:underline">Seuil d'alerte</button>
        </div>

        @foreach(['in' => 'Quantité apportée', 'out' => 'Quantité utilisée', 'adjust' => 'Quantité comptée en stock'] as $type => $label)
        <form x-show="panel === '{{ $type }}'" x-cloak action="{{ route('app.creche.supplies.move', $supply) }}" method="POST" class="mt-3 flex flex-wrap items-end gap-2">
            @csrf
            <input type="hidden" name="type" value="{{ $type }}">
            <div>
                <label class="block text-xs text-gray-600 mb-1">{{ $label }}</label>
                <input type="number" name="quantity" min="0" max="10000" required inputmode="numeric" class="w-32 px-3 py-2 border border-gray-300 rounded-lg">
            </div>
            <input type="text" name="note" maxlength="255" placeholder="Remarque (facultatif)" class="flex-1 min-w-[160px] px-3 py-2 border border-gray-300 rounded-lg">
            <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg text-sm font-semibold">Enregistrer</button>
        </form>
        @endforeach

        <form x-show="panel === 'settings'" x-cloak action="{{ route('app.creche.supplies.update', $supply) }}" method="POST" class="mt-3 flex flex-wrap items-end gap-2">
            @csrf
            @method('PUT')
            <div>
                <label class="block text-xs text-gray-600 mb-1">Seuil d'alerte</label>
                <input type="number" name="alert_threshold" value="{{ $supply->alert_threshold }}" min="0" max="1000" required class="w-28 px-3 py-2 border border-gray-300 rounded-lg">
            </div>
            <div>
                <label class="block text-xs text-gray-600 mb-1">Unité</label>
                <input type="text" name="unit" value="{{ $supply->unit }}" maxlength="20" required class="w-32 px-3 py-2 border border-gray-300 rounded-lg">
            </div>
            <input type="text" name="notes" value="{{ $supply->notes }}" maxlength="255" placeholder="Remarque (marque, taille...)" class="flex-1 min-w-[160px] px-3 py-2 border border-gray-300 rounded-lg">
            <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg text-sm font-semibold">Enregistrer</button>
        </form>
        @endif
    </div>
    @empty
    <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6 text-center text-gray-500">Aucune fourniture suivie pour {{ $student->first_name }}.</div>
    @endforelse

    @if($canWrite)
    <form action="{{ route('app.creche.supplies.store', $student) }}" method="POST" class="bg-white rounded-lg shadow-sm border border-gray-100 p-4 space-y-3">
        @csrf
        <h2 class="font-semibold text-gray-800">Suivre une nouvelle fourniture</h2>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div class="col-span-2">
                <label class="block text-xs text-gray-600 mb-1">Fourniture *</label>
                <input type="text" name="item" value="{{ old('item') }}" list="supply-items" required maxlength="50" placeholder="Ex : Couches" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                <datalist id="supply-items">@foreach($suggestions as $item)<option value="{{ $item }}">@endforeach</datalist>
            </div>
            <div>
                <label class="block text-xs text-gray-600 mb-1">Quantité apportée</label>
                <input type="number" name="quantity" value="{{ old('quantity') }}" min="0" max="10000" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
            </div>
            <div>
                <label class="block text-xs text-gray-600 mb-1">Seuil d'alerte</label>
                <input type="number" name="alert_threshold" value="{{ old('alert_threshold', $defaultThreshold) }}" min="0" max="1000" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
            </div>
        </div>
        <input type="text" name="unit" value="{{ old('unit') }}" maxlength="20" placeholder="Unité (unités, boîtes, paquets...)" class="w-full sm:w-64 px-3 py-2 border border-gray-300 rounded-lg">
        <button type="submit" class="px-4 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg text-sm font-semibold">Ajouter</button>
    </form>
    @endif

    @if($movements->isNotEmpty())
    <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-4">
        <h2 class="font-semibold text-gray-800 mb-2">Derniers mouvements</h2>
        <ul class="text-sm divide-y divide-gray-100">
            @foreach($movements as $movement)
            <li class="py-1.5 flex justify-between gap-3">
                <span>
                    <span class="text-gray-500">{{ $movement->moved_on->format('d/m') }}</span>
                    {{ $movement->supply->item }} — {{ $movement->type_label }}
                    @if($movement->note)<span class="text-gray-500">· {{ $movement->note }}</span>@endif
                </span>
                <span class="whitespace-nowrap {{ $movement->quantity < 0 ? 'text-red-700' : 'text-green-700' }}">{{ $movement->quantity > 0 ? '+' : '' }}{{ $movement->quantity }} → {{ $movement->quantity_after }}</span>
            </li>
            @endforeach
        </ul>
    </div>
    @endif
</div>
@endsection
