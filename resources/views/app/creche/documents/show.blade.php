@extends('layouts.app')

@section('title', $document->title)
@section('page_title', 'Document')

@section('content')
<div class="max-w-4xl mx-auto px-3 sm:px-6 py-4 space-y-4">

    <a href="{{ route('app.creche.documents.index') }}" class="text-primary hover:underline text-sm">← Documents</a>

    @if(session('success'))
    <div class="bg-green-100 border-l-4 border-green-500 text-green-700 px-4 py-3 rounded-lg">{{ session('success') }}</div>
    @endif

    <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-5 space-y-3">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h1 class="text-xl font-bold text-gray-900">{{ $document->title }}</h1>
                <p class="text-sm text-gray-500">{{ $document->category_label }} · {{ $document->targetLabel() }} · publié le {{ $document->created_at->format('d/m/Y') }}@if($document->author) par {{ $document->author->full_name }}@endif</p>
            </div>
            <form action="{{ route('app.creche.documents.destroy', $document) }}" method="POST" onsubmit="return confirm('Retirer ce document ? Les réponses déjà données sont conservées.')">
                @csrf
                @method('DELETE')
                <button type="submit" class="text-sm text-red-600 hover:underline">Retirer</button>
            </form>
        </div>
        @if($document->body)<div class="text-sm whitespace-pre-line bg-gray-50 rounded-lg p-3">{{ $document->body }}</div>@endif
        @if($document->file_path)<a href="{{ route('app.creche.documents.file', $document) }}" target="_blank" class="text-primary hover:underline text-sm">📎 {{ $document->file_name }}</a>@endif
    </div>

    @if($document->requires_signature)
    <div class="bg-white rounded-lg shadow-sm border border-gray-100 overflow-hidden">
        <h2 class="font-semibold text-gray-800 p-4 border-b border-gray-100">Réponses ({{ $signatures->only($children->pluck('id')->all())->count() }} / {{ $children->count() }})</h2>
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-600"><tr><th class="text-left py-2 px-3">Enfant</th><th class="text-left py-2 px-3">Réponse</th><th class="text-left py-2 px-3">Signé par</th><th class="text-left py-2 px-3">Le</th></tr></thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($children as $child)
                @php $signature = $signatures->get($child->id); @endphp
                <tr>
                    <td class="py-2 px-3"><span class="{{ $child?->gender_class }}">{{ $child->last_name }} {{ $child->first_name }}</span></td>
                    <td class="py-2 px-3">
                        @if($signature)
                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $signature->decision === 'accepted' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">{{ $signature->decision_label }}</span>
                        @if($signature->content_hash !== $currentHash)<span class="block text-xs text-amber-700">Document modifié depuis la signature</span>@endif
                        @else
                        <span class="px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-600">En attente</span>
                        @endif
                    </td>
                    <td class="py-2 px-3">
                        @if($signature)
                        « {{ $signature->signed_name }} »
                        @if($signature->signature_path)<a href="{{ route('app.creche.documents.signature', $signature) }}" target="_blank" class="text-primary hover:underline text-xs ml-1">signature</a>@endif
                        @endif
                    </td>
                    <td class="py-2 px-3 text-gray-500">{{ $signature?->signed_at->format('d/m/Y H:i') }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @if($otherSignatures->isNotEmpty())
        <p class="p-3 text-xs text-gray-500">{{ $otherSignatures->count() }} autre(s) réponse(s) d'enfants qui ne sont plus concernés (conservées).</p>
        @endif
    </div>
    @endif
</div>
@endsection
