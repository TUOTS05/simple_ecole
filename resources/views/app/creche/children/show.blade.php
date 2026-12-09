@extends('layouts.app')

@section('title', 'Dossier crèche — '.$student->first_name.' '.$student->last_name)
@section('page_title', 'Dossier crèche')

@section('content')
@php
    $group = $student->crecheClass();
    $months = $student->birth_date ? (int) $student->birth_date->diffInMonths(now()) : null;
    $show = fn ($value) => filled($value) ? e($value) : '<span class="text-gray-400">—</span>';
    $openForm = old('_form');
@endphp
<style>[x-cloak] { display: none !important; }</style>
<div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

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

    <!-- En-tête : identité -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6 flex flex-col sm:flex-row gap-6">
        <div class="w-28 h-28 shrink-0 rounded-xl bg-gray-100 overflow-hidden flex items-center justify-center text-5xl">
            @if($student->photo)
            <img src="{{ route('app.students.photo', $student) }}" alt="Photo de {{ $student->first_name }}" class="w-full h-full object-cover">
            @else
            👶
            @endif
        </div>
        <div class="flex-1">
            <h1 class="text-2xl font-bold text-gray-900"><span class="{{ $student?->gender_class }}">{{ $student->first_name }} {{ strtoupper($student->last_name) }}</span></h1>
            <p class="text-sm text-gray-500">Matricule {{ $student->matricule ?: '—' }}</p>
            <div class="mt-3 flex flex-wrap gap-2 text-sm">
                @if($group)<span class="px-3 py-1 rounded-full bg-pink-100 text-pink-800">🍼 {{ $group->name }}</span>@endif
                @if($months !== null)<span class="px-3 py-1 rounded-full bg-gray-100 text-gray-700">{{ $months }} mois · né(e) le {{ $student->birth_date->format('d/m/Y') }}</span>@endif
                <span class="px-3 py-1 rounded-full bg-gray-100 text-gray-700">{{ $student->gender === 'M' ? 'Garçon' : 'Fille' }}</span>
            </div>
        </div>
        <div class="flex flex-wrap sm:flex-nowrap sm:flex-col gap-2">
            <a href="{{ route('app.creche.journal.child', $student) }}" class="px-4 py-2 bg-pink-500 hover:bg-pink-600 text-white text-sm font-semibold rounded-lg text-center">📒 Journée</a>
            <a href="{{ route('app.creche.development', $student) }}" class="px-4 py-2 border border-gray-300 text-gray-700 text-sm rounded-lg text-center hover:bg-gray-50">🌱 Développement</a>
            <a href="{{ route('app.creche.supplies.index', $student) }}" class="px-4 py-2 border border-gray-300 text-gray-700 text-sm rounded-lg text-center hover:bg-gray-50">🧺 Fournitures</a>
            @if($canEdit)
            <a href="{{ route('app.creche.children.edit', $student) }}" class="px-4 py-2 bg-primary hover:bg-primary-dark text-white text-sm font-semibold rounded-lg text-center">Modifier le dossier</a>
            @endif
            @can('students.manage')
            <a href="{{ route('app.students.show', $student) }}" class="px-4 py-2 border border-gray-300 text-gray-700 text-sm rounded-lg text-center hover:bg-gray-50">Fiche élève</a>
            @endcan
        </div>
    </div>

    @if($profile->hasAlerts())
    <div class="bg-red-50 border-l-4 border-red-500 text-red-800 px-6 py-4 rounded-lg">
        <p class="font-bold">⚠ Points de vigilance</p>
        @if(filled($profile->allergies))<p class="mt-1"><strong>Allergies :</strong> {{ $profile->allergies }}</p>@endif
        @if(filled($profile->forbidden_foods))<p class="mt-1"><strong>Aliments interdits :</strong> {{ $profile->forbidden_foods }}</p>@endif
    </div>
    @endif

    @unless($group)
    <div class="bg-blue-50 border border-blue-200 text-blue-800 text-sm rounded-lg px-4 py-3">
        {{ $student->first_name }} n'est plus inscrit(e) dans un groupe de crèche : son historique crèche reste consultable ci-dessous, en lecture seule.
    </div>
    @endunless

    @unless($profile->exists)
    <div class="bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-lg px-4 py-3">
        Le profil de prise en charge n'est pas encore renseigné.
        @if($canEdit)<a href="{{ route('app.creche.children.edit', $student) }}" class="underline font-semibold">Le compléter</a>@endif
    </div>
    @endunless

    <!-- Personnes autorisées à récupérer l'enfant -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6" x-data="{ adding: {{ $openForm === 'new' || ($canEdit && $pickups->isEmpty()) ? 'true' : 'false' }} }">
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-lg font-semibold text-gray-800">🚸 Personnes autorisées à récupérer l'enfant</h2>
            @if($canEdit)
            <button type="button" @click="adding = !adding" class="text-sm text-primary font-semibold hover:underline" x-text="adding ? 'Fermer' : '+ Ajouter une personne'"></button>
            @endif
        </div>

        @if($canEdit)
        <datalist id="pickup-relationships">
            @foreach($relationships as $relationship)<option value="{{ $relationship }}">@endforeach
        </datalist>
        <div x-show="adding" x-cloak class="mb-6 border border-gray-200 rounded-lg p-4 bg-gray-50">
            @include('app.creche.children._pickup_form', [
                'pickup' => new \App\Models\AuthorizedPickup(['status' => 'authorized']),
                'action' => route('app.creche.pickups.store', $student),
                'method' => 'POST',
                'formId' => 'new',
            ])
        </div>
        @endif

        @if($pickups->isEmpty())
        <p class="text-sm text-red-600">Aucune personne enregistrée : le départ de l'enfant ne pourra pas être sécurisé.</p>
        @else
        <ul class="divide-y divide-gray-100">
            @foreach($pickups as $pickup)
            @php
                $state = $pickup->stateLabel();
                $badge = match ($state) {
                    'Autorisée' => 'bg-green-100 text-green-800',
                    'Interdite' => 'bg-red-600 text-white',
                    default => 'bg-gray-200 text-gray-700',
                };
            @endphp
            <li class="py-4" x-data="{ editing: {{ $openForm === 'pickup-'.$pickup->id ? 'true' : 'false' }} }">
                <div class="flex items-start gap-4">
                    <div class="w-14 h-14 shrink-0 rounded-full bg-gray-100 overflow-hidden flex items-center justify-center text-2xl">
                        @if($pickup->photo)
                        <img src="{{ route('app.creche.pickups.photo', $pickup) }}" alt="Photo de {{ $pickup->full_name }}" class="w-full h-full object-cover">
                        @else
                        👤
                        @endif
                    </div>
                    <div class="flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold text-gray-900">{{ $pickup->full_name }}</span>
                            <span class="text-sm text-gray-500">{{ $pickup->relationship }}</span>
                            <span class="px-2 py-0.5 text-xs rounded-full font-semibold {{ $badge }}">{{ $state === 'Interdite' ? 'NON AUTORISÉE' : $state }}</span>
                        </div>
                        <p class="text-sm text-gray-600">
                            @if($pickup->phone)📞 {{ $pickup->phone }}@endif
                            @if($pickup->starts_on || $pickup->ends_on)
                            · {{ $pickup->starts_on ? 'du '.$pickup->starts_on->format('d/m/Y') : '' }} {{ $pickup->ends_on ? 'au '.$pickup->ends_on->format('d/m/Y') : '' }}
                            @endif
                        </p>
                        @if($pickup->comment)<p class="text-sm text-gray-500 italic mt-1">{{ $pickup->comment }}</p>@endif
                    </div>
                    @if($canEdit)
                    <div class="flex flex-col items-end gap-1 text-sm">
                        <button type="button" @click="editing = !editing" class="text-primary hover:underline">Modifier</button>
                        <form action="{{ route('app.creche.pickups.destroy', $pickup) }}" method="POST" onsubmit="return confirm(@js('Retirer '.$pickup->full_name.' de la liste ?'))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-red-600 hover:underline">Retirer</button>
                        </form>
                    </div>
                    @endif
                </div>
                @if($canEdit)
                <div x-show="editing" x-cloak class="mt-4 border border-gray-200 rounded-lg p-4 bg-gray-50">
                    @include('app.creche.children._pickup_form', [
                        'action' => route('app.creche.pickups.update', $pickup),
                        'method' => 'PUT',
                        'formId' => 'pickup-'.$pickup->id,
                    ])
                </div>
                @endif
            </li>
            @endforeach
        </ul>
        @endif
    </div>

    @if($qrEnabled)
    <!-- QR code de retrait -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6" x-data="{ revoking: false }">
        <h2 class="text-lg font-semibold text-gray-800 mb-3">📱 QR code de retrait</h2>
        @if($qrToken)
        <div class="flex flex-wrap items-start gap-6">
            @if($canEdit)
            <img src="{{ route('app.creche.qr.image', $student) }}" alt="QR de retrait" class="w-36 h-36 border rounded">
            @endif
            <div class="text-sm space-y-1">
                <p><span class="px-2 py-0.5 rounded-full bg-green-100 text-green-800 font-semibold text-xs">Actif</span></p>
                <p>Émis le {{ $qrToken->created_at->format('d/m/Y') }}@if($qrToken->issuer) par {{ $qrToken->issuer->full_name }}@endif</p>
                <p>Valable jusqu'au {{ $qrToken->expires_at?->format('d/m/Y') ?? '—' }}</p>
                <p>Utilisé {{ $qrToken->use_count }} fois @if($qrToken->last_used_at)(dernière fois le {{ $qrToken->last_used_at->format('d/m/Y à H:i') }})@endif</p>
                @if($canEdit)
                <div class="flex flex-wrap gap-3 pt-2">
                    <a href="{{ route('app.creche.qr.card', $student) }}" target="_blank" class="text-primary hover:underline">🖨 Imprimer la carte</a>
                    <form action="{{ route('app.creche.qr.issue', $student) }}" method="POST" onsubmit="return confirm('Le QR actuel ne fonctionnera plus. Continuer ?')">
                        @csrf
                        <button type="submit" class="text-primary hover:underline">Renouveler</button>
                    </form>
                    <button type="button" @click="revoking = !revoking" class="text-red-600 hover:underline">Révoquer (perdu, volé…)</button>
                </div>
                <form x-show="revoking" x-cloak action="{{ route('app.creche.qr.revoke', $qrToken) }}" method="POST" class="flex gap-2 pt-2">
                    @csrf
                    <input type="text" name="reason" required maxlength="255" placeholder="Motif de la révocation" class="flex-1 px-3 py-2 border border-gray-300 rounded-lg">
                    <button type="submit" class="px-3 py-2 bg-red-600 text-white rounded-lg text-sm font-semibold">Révoquer</button>
                </form>
                @endif
            </div>
        </div>
        @else
        <p class="text-sm text-gray-600 mb-3">Aucun QR de retrait actif pour {{ $student->first_name }}.</p>
        @if($canEdit)
        <form action="{{ route('app.creche.qr.issue', $student) }}" method="POST" class="flex flex-wrap items-end gap-3">
            @csrf
            <div>
                <label class="block text-xs text-gray-600 mb-1">Valable jusqu'au (vide = durée par défaut)</label>
                <input type="date" name="expires_on" min="{{ today()->addDay()->toDateString() }}" class="px-3 py-2 border border-gray-300 rounded-lg">
            </div>
            <button type="submit" class="px-4 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg text-sm font-semibold">Émettre un QR de retrait</button>
        </form>
        @endif
        @endif
        <p class="text-xs text-gray-400 mt-3">Les parents retrouvent ce QR dans leur espace. Il ne contient aucune donnée personnelle et ne dispense pas de vérifier que la personne figure dans la liste.</p>
    </div>
    @endif

    <!-- Profil de prise en charge -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-3">📋 Informations générales</h2>
            <dl class="text-sm space-y-2">
                <div class="flex justify-between gap-4"><dt class="text-gray-500">Entrée en crèche</dt><dd>{!! $show($profile->entry_date?->format('d/m/Y')) !!}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-gray-500">Régime de garde</dt><dd>{!! $show($profile->care_arrangement_label) !!}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-gray-500">Personne référente</dt><dd>{!! $show($profile->referent?->full_name) !!}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-gray-500">Adresse</dt><dd class="text-right">{!! $show($student->current_address) !!}</dd></div>
            </dl>
        </div>

        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-3">👪 Famille</h2>
            <dl class="text-sm space-y-2">
                <div class="flex justify-between gap-4"><dt class="text-gray-500">Père</dt><dd class="text-right">{!! $show(trim($student->father_name.' '.$student->father_phone)) !!}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-gray-500">Mère</dt><dd class="text-right">{!! $show(trim($student->mother_name.' '.$student->mother_phone)) !!}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-gray-500">Tuteur / responsable</dt><dd class="text-right">{!! $show(trim($student->guardian_name.' '.($student->guardian_relation ? '('.$student->guardian_relation.')' : '').' '.$student->guardian_phone)) !!}</dd></div>
            </dl>
        </div>

        @foreach(['feeding' => '🍼 Alimentation', 'sleep' => '😴 Sommeil', 'hygiene' => '🧼 Hygiène'] as $section => $title)
        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-3">{{ $title }}</h2>
            <dl class="text-sm space-y-2">
                @if($section === 'feeding')
                <div class="flex justify-between gap-4"><dt class="text-gray-500">Allaitement / lait artificiel</dt><dd>{{ $profile->breastfed ? 'Allaité' : '' }}{{ $profile->breastfed && $profile->formula_fed ? ' · ' : '' }}{{ $profile->formula_fed ? 'Lait artificiel' : '' }}@if(! $profile->breastfed && ! $profile->formula_fed)<span class="text-gray-400">—</span>@endif</dd></div>
                @endif
                @if($section === 'sleep')
                <div class="flex justify-between gap-4"><dt class="text-gray-500">Tétine</dt><dd>{{ $profile->pacifier ? 'Oui' : 'Non' }}</dd></div>
                @endif
                @foreach(\App\Models\ChildCareProfile::SECTIONS[$section] as $field => $label)
                <div class="flex justify-between gap-4"><dt class="text-gray-500 shrink-0">{{ $label }}</dt><dd class="text-right whitespace-pre-line">{!! $show($profile->{$field}) !!}</dd></div>
                @endforeach
            </dl>
        </div>
        @endforeach

        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-3">💬 Particularités</h2>
            <p class="text-sm whitespace-pre-line">{!! $show($profile->particularities) !!}</p>
            @if($profile->updatedBy)
            <p class="text-xs text-gray-400 mt-4">Mis à jour le {{ $profile->updated_at->format('d/m/Y à H:i') }} par {{ $profile->updatedBy->full_name }}</p>
            @endif
        </div>
    </div>
</div>
@endsection
