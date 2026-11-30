@extends('layouts.app')

@section('title', 'QR de retrait — '.$student->first_name)
@section('page_title', 'QR de retrait')

@section('content')
<div class="max-w-md mx-auto px-3 py-4 space-y-4">

    <a href="{{ route('parent.creche.day', $student->id) }}" class="text-primary hover:underline text-sm">← La journée de {{ $student->first_name }}</a>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 text-center space-y-3">
        <h1 class="text-xl font-bold text-gray-900">{{ $student->first_name }}</h1>
        @if($token)
        <img src="{{ route('parent.creche.qr.image', $student->id) }}" alt="QR de retrait de {{ $student->first_name }}" class="mx-auto w-64 h-64">
        <p class="text-sm text-gray-600">Valable jusqu'au {{ $token->expires_at?->format('d/m/Y') ?? '—' }}</p>
        <div class="text-left text-sm text-gray-700 bg-gray-50 rounded-lg p-3 space-y-1">
            <p>• Présentez ce QR à l'équipe au moment de récupérer {{ $student->first_name }}.</p>
            <p>• La personne qui vient doit aussi figurer dans la liste des personnes autorisées.</p>
            <p>• Ne partagez pas ce QR. En cas de perte ou de vol, prévenez la crèche : il sera désactivé.</p>
        </div>
        @else
        <p class="text-gray-600">Aucun QR de retrait n'a encore été émis pour {{ $student->first_name }}. Demandez-le à la crèche.</p>
        @endif
    </div>
</div>
@endsection
