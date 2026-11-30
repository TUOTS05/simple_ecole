@extends('layouts.app')

@section('title', $document->title)
@section('page_title', 'Document de la crèche')

@section('content')
<div class="max-w-2xl mx-auto px-3 sm:px-6 py-4 space-y-4">

    <a href="{{ route('parent.creche.child', ['student' => $student->id, 'tab' => 'documents']) }}" class="text-primary hover:underline text-sm">← Documents de {{ $student->first_name }}</a>

    @if(session('success'))
    <div class="bg-green-100 border-l-4 border-green-500 text-green-700 px-4 py-3 rounded-lg">{{ session('success') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-100 border-l-4 border-red-500 text-red-700 px-4 py-3 rounded-lg">
        @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
    </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-3">
        <h1 class="text-xl font-bold text-gray-900">{{ $document->title }}</h1>
        <p class="text-sm text-gray-500">{{ $document->category_label }} · concernant {{ $student->first_name }} · publié le {{ $document->created_at->format('d/m/Y') }}</p>
        @if($document->body)<div class="text-sm whitespace-pre-line bg-gray-50 rounded-lg p-3">{{ $document->body }}</div>@endif
        @if($document->file_path)<a href="{{ route('parent.creche.document.file', ['student' => $student->id, 'document' => $document->id]) }}" target="_blank" class="text-primary hover:underline text-sm">📎 Lire le document joint ({{ $document->file_name }})</a>@endif
    </div>

    @if($document->requires_signature)
        @if($signature)
        <div class="rounded-xl p-4 {{ $signature->decision === 'accepted' ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200' }}">
            <p class="font-semibold">Réponse : {{ $signature->decision_label }}</p>
            <p class="text-sm">Signé « {{ $signature->signed_name }} » le {{ $signature->signed_at->format('d/m/Y à H:i') }}.</p>
            <p class="text-xs text-gray-500 mt-1">Cette réponse est définitive. Pour la modifier, contactez la crèche.</p>
        </div>
        @else
        <form action="{{ route('parent.creche.document.sign', ['student' => $student->id, 'document' => $document->id]) }}" method="POST" class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4"
              x-data="signaturePad()" @submit="save()">
            @csrf
            <h2 class="font-semibold text-gray-800">Votre réponse pour {{ $student->first_name }}</h2>
            <div class="flex flex-wrap gap-3">
                @foreach(\App\Models\CareDocumentSignature::DECISIONS as $key => $label)
                <label class="px-4 py-2 rounded-lg border-2 border-gray-200 cursor-pointer has-[:checked]:border-primary has-[:checked]:bg-primary/10">
                    <input type="radio" name="decision" value="{{ $key }}" class="sr-only" {{ old('decision') === $key ? 'checked' : '' }} required> {{ $label }}
                </label>
                @endforeach
            </div>
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="read" value="1" required class="mt-0.5 rounded border-gray-300"> J'ai lu le document ci-dessus.</label>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Votre nom complet (vaut signature) *</label>
                <input type="text" name="signed_name" value="{{ old('signed_name', auth()->user()->full_name) }}" required maxlength="150" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Signature (facultatif) — tracez avec le doigt ou la souris</label>
                <canvas x-ref="pad" width="500" height="160" class="w-full h-40 border border-gray-300 rounded-lg bg-white touch-none"
                        @pointerdown="start($event)" @pointermove="move($event)" @pointerup="drawing = false" @pointerleave="drawing = false"></canvas>
                <button type="button" @click="clear()" class="text-xs text-gray-500 hover:underline mt-1">Effacer</button>
                <input type="hidden" name="signature" x-ref="data">
            </div>
            <button type="submit" class="w-full py-3 bg-primary hover:bg-primary-dark text-white rounded-lg font-bold">Envoyer ma réponse (définitive)</button>
        </form>
        <script>
            function signaturePad() {
                return {
                    drawing: false, dirty: false,
                    point(e) { const r = this.$refs.pad.getBoundingClientRect(); return [(e.clientX - r.left) * this.$refs.pad.width / r.width, (e.clientY - r.top) * this.$refs.pad.height / r.height]; },
                    start(e) { this.drawing = true; this.dirty = true; const c = this.$refs.pad.getContext('2d'); c.lineWidth = 2.5; c.lineCap = 'round'; c.beginPath(); c.moveTo(...this.point(e)); },
                    move(e) { if (!this.drawing) return; const c = this.$refs.pad.getContext('2d'); c.lineTo(...this.point(e)); c.stroke(); },
                    clear() { this.$refs.pad.getContext('2d').clearRect(0, 0, this.$refs.pad.width, this.$refs.pad.height); this.dirty = false; },
                    save() { this.$refs.data.value = this.dirty ? this.$refs.pad.toDataURL('image/png') : ''; },
                };
            }
        </script>
        @endif
    @endif
</div>
@endsection
