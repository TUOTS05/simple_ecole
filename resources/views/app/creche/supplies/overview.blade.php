@extends('layouts.app')

@section('title', 'Fournitures')
@section('page_title', 'Fournitures des enfants')

@section('content')
<div class="max-w-4xl mx-auto px-3 sm:px-6 py-4 space-y-4">

    <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-4">
        <h2 class="font-bold text-gray-800 mb-2">À réclamer aux parents ({{ $low->count() }})</h2>
        @if($low->isEmpty())
        <p class="text-sm text-gray-500">Aucune fourniture n'est sous son seuil d'alerte.</p>
        @else
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach($low as $row)
            <li class="py-2 flex justify-between gap-3">
                <a href="{{ route('app.creche.supplies.index', $row['child']) }}" class="font-medium hover:underline">{{ $row['child']->first_name }} {{ $row['child']->last_name }}</a>
                <span class="text-red-700 font-semibold">{{ $row['supply']->item }} : {{ $row['supply']->quantity }} {{ $row['supply']->unit }}</span>
            </li>
            @endforeach
        </ul>
        @endif
    </div>

    <div class="bg-white rounded-lg shadow-sm border border-gray-100 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-600">
                <tr><th class="text-left py-2 px-3">Enfant</th><th class="text-left py-2 px-3">Groupe</th><th class="text-left py-2 px-3">Stocks</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($children as $child)
                <tr>
                    <td class="py-2 px-3"><a href="{{ route('app.creche.supplies.index', $child) }}" class="text-primary font-medium hover:underline"><span class="{{ $child?->gender_class }}">{{ $child->first_name }} {{ $child->last_name }}</span></a></td>
                    <td class="py-2 px-3">{{ $child->crecheClass()?->name }}</td>
                    <td class="py-2 px-3">
                        @forelse($child->supplies as $supply)
                        <span class="inline-block mr-2 mb-1 px-2 py-0.5 rounded {{ $supply->isLow() ? 'bg-red-100 text-red-800' : 'bg-gray-100 text-gray-700' }}">{{ $supply->item }} : {{ $supply->quantity }}</span>
                        @empty
                        <span class="text-gray-400">—</span>
                        @endforelse
                    </td>
                </tr>
                @empty
                <tr><td colspan="3" class="py-6 text-center text-gray-500">Aucun enfant dans vos groupes.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
