@extends('layouts.app')

@section('title', 'Nouveau document')
@section('page_title', 'Nouveau document pour les parents')

@section('content')
@php $input = 'w-full px-3 py-2 border border-gray-300 rounded-lg'; @endphp
<div class="max-w-3xl mx-auto px-3 sm:px-6 py-4 space-y-4">

    <a href="{{ route('app.creche.documents.index') }}" class="text-primary hover:underline text-sm">← Documents</a>

    @if($errors->any())
    <div class="bg-red-100 border-l-4 border-red-500 text-red-700 px-4 py-3 rounded-lg">
        @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
    </div>
    @endif

    <form action="{{ route('app.creche.documents.store') }}" method="POST" enctype="multipart/form-data" class="bg-white rounded-lg shadow-sm border border-gray-100 p-4 space-y-4"
          x-data="{ scope: @js(old('scope', 'all')) }">
        @csrf
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Titre *</label>
                <input type="text" name="title" value="{{ old('title') }}" required maxlength="150" placeholder="Ex : Autorisation de prise de photos" class="{{ $input }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Type *</label>
                <select name="category" class="{{ $input }} bg-white">
                    @foreach(\App\Models\CareDocument::CATEGORIES as $key => $label)
                    <option value="{{ $key }}" {{ old('category') === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Texte du document</label>
            <textarea name="body" rows="8" maxlength="10000" class="{{ $input }}" placeholder="J'autorise la crèche à photographier mon enfant dans le cadre des activités...">{{ old('body') }}</textarea>
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Ou / et un PDF joint (5 Mo max.)</label>
            <input type="file" name="file" accept="application/pdf" class="text-sm w-full max-w-full">
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Destinataires *</label>
                <select name="scope" x-model="scope" class="{{ $input }} bg-white">
                    @foreach(\App\Models\CareDocument::SCOPES as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div x-show="scope === 'group'" x-cloak>
                <label class="block text-sm font-medium text-gray-700 mb-1">Groupe</label>
                <select name="school_class_id" class="{{ $input }} bg-white">
                    <option value="">—</option>
                    @foreach($groups as $group)<option value="{{ $group->id }}" {{ (string) old('school_class_id') === (string) $group->id ? 'selected' : '' }}>{{ $group->name }}</option>@endforeach
                </select>
            </div>
            <div x-show="scope === 'child'" x-cloak>
                <label class="block text-sm font-medium text-gray-700 mb-1">Enfant</label>
                <select name="student_id" class="{{ $input }} bg-white">
                    <option value="">—</option>
                    @foreach($children as $child)<option value="{{ $child->id }}" {{ (string) old('student_id') === (string) $child->id ? 'selected' : '' }}>{{ $child->last_name }} {{ $child->first_name }}</option>@endforeach
                </select>
            </div>
        </div>

        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="requires_signature" value="1" {{ old('requires_signature', '1') ? 'checked' : '' }} class="rounded border-gray-300 text-primary">
            Demander une réponse signée (j'accepte / je refuse)
        </label>

        <button type="submit" class="px-5 py-3 bg-primary hover:bg-primary-dark text-white rounded-lg font-semibold">Publier aux parents</button>
    </form>
</div>
<style>[x-cloak] { display: none !important; }</style>
@endsection
