@extends('layouts.app')

@section('title', $student->first_name.' à la crèche')
@section('page_title', 'Mon enfant à la crèche')

@section('content')
@php
    $card = 'bg-white rounded-xl shadow-sm border border-gray-100 p-4';
    $h = 'text-sm font-bold text-gray-500 uppercase tracking-wider mb-2';
    $show = fn ($value) => filled($value) ? e($value) : '<span class="text-gray-400">—</span>';
@endphp
<div class="max-w-3xl mx-auto px-3 sm:px-6 py-4 space-y-4">

    <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
        <a href="{{ route('parent.child.details', $student->id) }}" class="text-primary hover:underline">← Fiche de {{ $student->first_name }}</a>
        <div class="flex gap-2">
            <a href="{{ route('parent.creche.day', $student->id) }}" class="px-3 py-1.5 bg-pink-600 text-white rounded-lg font-semibold">📒 Journée</a>
            <a href="{{ route('parent.messages.index') }}" class="px-3 py-1.5 border border-gray-300 rounded-lg">Messages</a>
            <a href="{{ route('parent.payments.index', $student->id) }}" class="px-3 py-1.5 border border-gray-300 rounded-lg">Paiements</a>
        </div>
    </div>

    <h1 class="text-2xl font-bold text-gray-900"><span class="{{ $student?->gender_class }}">{{ $student->first_name }} {{ $student->last_name }}</span></h1>

    @if(session('success'))
    <div class="bg-green-100 border-l-4 border-green-500 text-green-700 px-4 py-3 rounded-lg">{{ session('success') }}</div>
    @endif

    <!-- Onglets -->
    <div class="flex flex-wrap gap-2">
        @foreach($tabs as $key => $label)
        <a href="{{ route('parent.creche.child', ['student' => $student->id, 'tab' => $key]) }}"
           class="px-3 py-2 rounded-lg text-sm font-medium {{ $tab === $key ? 'bg-primary text-white' : 'bg-white border border-gray-200 text-gray-700' }}">{{ $label }}</a>
        @endforeach
    </div>

    @switch($tab)
    @case('profile')
        @if($profile->hasAlerts())
        <div class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-800">
            <strong>⚠ Allergies / aliments interdits connus de la crèche :</strong> {{ collect([$profile->allergies, $profile->forbidden_foods])->filter()->implode(' — ') }}
        </div>
        @endif
        <div class="{{ $card }}">
            <h2 class="{{ $h }}">Habitudes connues de l'équipe</h2>
            <dl class="text-sm grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-1">
                <div class="flex justify-between gap-3"><dt class="text-gray-500">Lait</dt><dd>{!! $show($profile->milk_type) !!}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-gray-500">Quantité habituelle</dt><dd>{!! $show($profile->usual_quantity) !!}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-gray-500">Sieste</dt><dd>{!! $show(trim($profile->usual_sleep_time.' '.$profile->usual_sleep_duration)) !!}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-gray-500">Doudou</dt><dd>{!! $show($profile->comforter) !!}</dd></div>
            </dl>
            <p class="text-xs text-gray-500 mt-2">Une information à corriger ? Signalez-la à la crèche ou dans le champ ci-dessous.</p>
        </div>
        <form action="{{ route('parent.creche.particularities', $student->id) }}" method="POST" class="{{ $card }} space-y-2">
            @csrf
            @method('PUT')
            <h2 class="{{ $h }}">Ce que vous souhaitez dire à l'équipe</h2>
            <textarea name="particularities" rows="4" maxlength="2000" placeholder="Habitudes, rituels, changements récents..." class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">{{ old('particularities', $profile->particularities) }}</textarea>
            <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg text-sm font-semibold">Enregistrer</button>
        </form>
        <div class="{{ $card }}">
            <h2 class="{{ $h }}">Personnes autorisées à récupérer {{ $student->first_name }}</h2>
            <ul class="text-sm space-y-1">
                @forelse($pickups as $pickup)
                <li class="flex justify-between gap-3"><span>{{ $pickup->full_name }} <span class="text-gray-500">({{ $pickup->relationship }})</span></span><span class="{{ $pickup->status === 'forbidden' ? 'text-red-700 font-semibold' : 'text-gray-600' }}">{{ $pickup->stateLabel() }}</span></li>
                @empty
                <li class="text-gray-500">Aucune personne enregistrée : contactez la crèche.</li>
                @endforelse
            </ul>
        </div>
        @if($development->isNotEmpty())
        <div class="{{ $card }}">
            <h2 class="{{ $h }}">🌱 Développement</h2>
            <ul class="text-sm space-y-1">
                @foreach($development as $observation)
                <li class="flex justify-between gap-3"><span>{{ $observation->domain }}</span><span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $observation->level_badge_class }}">{{ $observation->level_label }}</span></li>
                @endforeach
            </ul>
        </div>
        @endif
        @if($supplies->isNotEmpty())
        <div class="{{ $card }}">
            <h2 class="{{ $h }}">🧺 Fournitures à la crèche</h2>
            <ul class="text-sm space-y-1">
                @foreach($supplies as $supply)
                <li class="flex justify-between gap-3"><span>{{ $supply->item }}</span><span class="{{ $supply->isLow() ? 'text-red-700 font-semibold' : '' }}">{{ $supply->quantity }} {{ $supply->unit }}{{ $supply->isLow() ? ' — à apporter' : '' }}</span></li>
                @endforeach
            </ul>
        </div>
        @endif
        @break

    @case('presence')
        <div class="{{ $card }}">
            <table class="w-full text-sm">
                <thead class="text-gray-500 text-xs uppercase"><tr><th class="text-left py-1">Jour</th><th class="text-left">Arrivée</th><th class="text-left">Départ</th><th class="text-left">Statut</th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($attendances as $attendance)
                    <tr>
                        <td class="py-1.5">{{ $attendance->date->translatedFormat('D d/m') }}</td>
                        <td>{{ $attendance->checked_in_at?->format('H:i') ?? '—' }}</td>
                        <td>{{ $attendance->checked_out_at?->format('H:i') ?? '—' }}@if($attendance->pickupPerson) <span class="text-gray-500">avec {{ $attendance->pickupPerson->full_name }}</span>@endif</td>
                        <td>{{ $attendance->status_label }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="py-4 text-center text-gray-500">Aucune présence enregistrée.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="mt-3">{{ $attendances->links() }}</div>
        </div>
        @break

    @case('history')
        @php $labels = ['meal' => '🍽️ Repas', 'bottle' => '🍼 Biberons', 'sleep' => '😴 Sommeil', 'diaper' => '🧷 Changes', 'activity' => '🎨 Activités', 'observation' => '📝 Observations']; @endphp
        <div class="flex flex-wrap items-center gap-2 text-sm">
            @foreach($labels as $key => $label)
            <a href="{{ route('parent.creche.child', ['student' => $student->id, 'tab' => 'history', 'rubric' => $key, 'days' => $days]) }}" class="px-3 py-1.5 rounded-lg {{ $rubric === $key ? 'bg-gray-800 text-white' : 'bg-white border border-gray-200' }}">{{ $label }}</a>
            @endforeach
            <span class="ml-auto">
                @foreach([7, 30, 90] as $n)
                <a href="{{ route('parent.creche.child', ['student' => $student->id, 'tab' => 'history', 'rubric' => $rubric, 'days' => $n]) }}" class="{{ $days === $n ? 'font-bold' : 'text-primary' }}">{{ $n }} j</a>
                @endforeach
            </span>
        </div>
        <div class="{{ $card }} space-y-3">
            @forelse($events as $date => $dayEvents)
            <div>
                <a href="{{ route('parent.creche.day', ['student' => $student->id, 'date' => $date]) }}" class="text-sm font-semibold text-gray-800 hover:underline">{{ \Carbon\Carbon::parse($date)->translatedFormat('l d F') }}</a>
                <ul class="text-sm mt-1 space-y-0.5">
                    @foreach($dayEvents as $event)
                    <li><span class="font-mono text-gray-500">{{ str_replace(':', 'h', $event->startLabel()) }}</span> {{ $event->summary() ?: $event->type_label }}@if($event->notes) <span class="text-gray-500 italic">· {{ $event->notes }}</span>@endif</li>
                    @endforeach
                </ul>
            </div>
            @empty
            <p class="text-sm text-gray-500 text-center py-4">Rien d'enregistré sur cette période.</p>
            @endforelse
        </div>
        @break

    @case('incidents')
        @if($incidents === null)
        <div class="{{ $card }} text-sm text-gray-600">La crèche vous informe directement en cas d'incident.</div>
        @else
        @forelse($incidents as $incident)
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-4">
            <h2 class="font-semibold text-amber-900">⚠ {{ $incident->type_label }} — {{ $incident->occurred_on->format('d/m/Y') }} à {{ str_replace(':', 'h', $incident->timeLabel()) }}</h2>
            <p class="text-sm mt-1">{{ $incident->description }}</p>
            @if($incident->action_taken)<p class="text-sm mt-1"><strong>Ce que nous avons fait :</strong> {{ $incident->action_taken }}</p>@endif
        </div>
        @empty
        <div class="{{ $card }} text-sm text-gray-600">Aucun incident.</div>
        @endforelse
        @endif
        @break

    @case('documents')
        <div class="{{ $card }} divide-y divide-gray-100">
            @forelse($documents as $document)
            @php $signature = $signatures->get($document->id); @endphp
            <a href="{{ route('parent.creche.document', ['student' => $student->id, 'document' => $document->id]) }}" class="flex flex-wrap items-center justify-between gap-2 py-3 hover:bg-gray-50">
                <span><span class="font-medium">{{ $document->title }}</span> <span class="text-sm text-gray-500">· {{ $document->category_label }}</span></span>
                @if(! $document->requires_signature)
                <span class="text-xs text-gray-500">Information</span>
                @elseif($signature)
                <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $signature->decision === 'accepted' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">{{ $signature->decision_label }}</span>
                @else
                <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">À signer</span>
                @endif
            </a>
            @empty
            <p class="py-4 text-sm text-gray-500 text-center">Aucun document pour le moment.</p>
            @endforelse
        </div>
        @break
    @endswitch
</div>
@endsection
