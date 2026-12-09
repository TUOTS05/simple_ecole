@extends('layouts.app')

@section('title', 'Documents de la crèche')
@section('page_title', 'Documents et autorisations')

@section('content')
<div class="max-w-5xl mx-auto px-3 sm:px-6 py-4 space-y-4">

    @if(session('success'))
    <div class="bg-green-100 border-l-4 border-green-500 text-green-700 px-4 py-3 rounded-lg">{{ session('success') }}</div>
    @endif

    <div class="flex justify-end">
        <a href="{{ route('app.creche.documents.create') }}" class="px-4 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg font-semibold">+ Nouveau document</a>
    </div>

    <div class="bg-white rounded-lg shadow-sm border border-gray-100 divide-y divide-gray-100">
        @forelse($documents as $document)
        <a href="{{ route('app.creche.documents.show', $document) }}" class="block p-4 hover:bg-gray-50">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <span class="font-semibold text-gray-900">{{ $document->title }}</span>
                    <span class="text-sm text-gray-500">· {{ $document->category_label }} · {{ $document->targetLabel() }}</span>
                </div>
                @if($document->requires_signature)
                <span class="text-sm {{ $document->signatures_count >= $expected[$document->id] && $expected[$document->id] ? 'text-green-700' : 'text-amber-700' }} font-semibold">
                    {{ $document->signatures_count }} réponse(s) / {{ $expected[$document->id] }} enfant(s)
                </span>
                @else
                <span class="text-sm text-gray-500">Information (sans signature)</span>
                @endif
            </div>
            <p class="text-xs text-gray-400 mt-1">Publié le {{ $document->created_at->format('d/m/Y') }}</p>
        </a>
        @empty
        <p class="p-8 text-center text-gray-500">Aucun document publié.</p>
        @endforelse
    </div>
    <div class="px-4 py-3">{{ $documents->links() }}</div>
</div>
@endsection
