@extends('layouts.app')

@section('title', 'Rapports de la crèche')
@section('page_title', 'Rapports de la crèche')

@section('content')
@php
    $query = array_filter(['type' => $type, 'group' => $groupId, 'from' => $hasPeriod ? $from->toDateString() : null, 'to' => $hasPeriod ? $to->toDateString() : null]);
    $presets = [
        'Aujourd\'hui' => [today(), today()],
        'Cette semaine' => [today()->startOfWeek(), today()],
        'Ce mois' => [today()->startOfMonth(), today()],
        'Mois dernier' => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()],
    ];
@endphp
<div class="max-w-7xl mx-auto px-3 sm:px-6 py-4 space-y-4">

    <!-- Type de rapport -->
    <div class="flex flex-wrap gap-2">
        @foreach($types as $key => $label)
        <a href="{{ route('app.creche.reports.index', array_merge($query, ['type' => $key])) }}"
           class="px-3 py-2 rounded-lg text-sm font-medium {{ $type === $key ? 'bg-primary text-white' : 'bg-white border border-gray-200 text-gray-700 hover:border-primary' }}">{{ $label }}</a>
        @endforeach
    </div>

    <!-- Filtres -->
    <form method="GET" class="bg-white rounded-lg shadow-sm border border-gray-100 p-4 flex flex-wrap items-end gap-3">
        <input type="hidden" name="type" value="{{ $type }}">
        <div>
            <label class="block text-xs text-gray-600 mb-1">Groupe</label>
            <select name="group" class="px-3 py-2 border border-gray-300 rounded-lg bg-white">
                <option value="">Tous les groupes</option>
                @foreach($groups as $group)
                <option value="{{ $group->id }}" {{ $groupId === $group->id ? 'selected' : '' }}>{{ $group->name }}</option>
                @endforeach
            </select>
        </div>
        @if($hasPeriod)
        <div>
            <label class="block text-xs text-gray-600 mb-1">Du</label>
            <input type="date" name="from" value="{{ $from->toDateString() }}" max="{{ today()->toDateString() }}" class="px-3 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label class="block text-xs text-gray-600 mb-1">Au</label>
            <input type="date" name="to" value="{{ $to->toDateString() }}" max="{{ today()->toDateString() }}" class="px-3 py-2 border border-gray-300 rounded-lg">
        </div>
        @endif
        <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg font-semibold">Afficher</button>
        @if($hasPeriod)
        <div class="flex flex-wrap gap-2 text-sm">
            @foreach($presets as $label => [$start, $end])
            <a href="{{ route('app.creche.reports.index', array_merge($query, ['from' => $start->toDateString(), 'to' => $end->toDateString()])) }}" class="text-primary hover:underline">{{ $label }}</a>
            @endforeach
        </div>
        @endif
    </form>

    <!-- Rapport -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-100">
        <div class="flex flex-wrap items-center justify-between gap-2 p-4 border-b border-gray-100">
            <h1 class="font-bold text-gray-800">{{ $report['title'] }}</h1>
            <div class="flex gap-2 text-sm">
                @foreach(['pdf' => '📄 PDF', 'xlsx' => '📊 Excel', 'csv' => '🧾 CSV'] as $format => $label)
                <a href="{{ route('app.creche.reports.export', array_merge($query, ['format' => $format])) }}" class="px-3 py-1.5 border border-gray-300 rounded-lg hover:bg-gray-50">{{ $label }}</a>
                @endforeach
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-600">
                    <tr>@foreach($report['headings'] as $heading)<th class="text-left py-2 px-3 font-semibold whitespace-nowrap">{{ $heading }}</th>@endforeach</tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($report['rows'] as $row)
                    <tr>@foreach($row as $cell)<td class="py-2 px-3 align-top">{{ $cell ?? '—' }}</td>@endforeach</tr>
                    @empty
                    <tr><td colspan="{{ count($report['headings']) }}" class="py-8 text-center text-gray-500">Aucune donnée pour ces critères.</td></tr>
                    @endforelse
                </tbody>
                @if($report['totals'] && $report['rows'])
                <tfoot class="bg-gray-50 font-semibold">
                    <tr>@foreach($report['totals'] as $cell)<td class="py-2 px-3">{{ $cell }}</td>@endforeach</tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>
    <p class="text-xs text-gray-500">Le rapport financier de la crèche se trouve dans les rapports existants (États de scolarité, Extras › Impayés) : la crèche utilise la même facturation.</p>
</div>
@endsection
