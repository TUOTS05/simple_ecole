@extends('layouts.app')

@section('title', 'Départ enfant')
@section('page_title', 'Départ enfant')

@section('content')
<div class="max-w-3xl mx-auto px-3 sm:px-6 py-4 space-y-4">

    @if(session('qr_error'))
    <div class="rounded-xl bg-red-600 text-white p-5 text-center shadow-lg" role="alert">
        <div class="text-2xl font-extrabold">⛔ QR REFUSÉ</div>
        <p class="mt-1">{{ session('qr_error') }}</p>
    </div>
    @endif

    <form method="GET" class="bg-white rounded-lg shadow-sm border border-gray-100 p-4 flex gap-2">
        <input type="search" name="search" value="{{ $search }}" autofocus placeholder="Nom, prénom ou matricule de l'enfant"
               class="flex-1 px-4 py-3 border border-gray-300 rounded-lg text-lg">
        <button type="submit" class="px-5 py-3 bg-primary hover:bg-primary-dark text-white rounded-lg font-semibold">Rechercher</button>
    </form>

    @if(session('current_school')?->setting('creche.qr_enabled'))
    <!-- Scanner le QR de retrait présenté par la famille -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-4 text-center space-y-3">
        <button type="button" id="qr-start" class="px-5 py-3 bg-gray-800 hover:bg-gray-900 text-white rounded-lg font-semibold">📷 Scanner un QR de retrait</button>
        <button type="button" id="qr-stop" class="hidden px-5 py-3 bg-gray-200 text-gray-800 rounded-lg font-semibold">Arrêter la caméra</button>
        <div id="qr-reader" class="hidden mx-auto max-w-xs"></div>
        <p id="qr-feedback" class="text-sm text-red-600 hidden"></p>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
    <script>
        (function () {
            const scanBase = @json(url('/app/creche/departure/qr'));
            const start = document.getElementById('qr-start');
            const stop = document.getElementById('qr-stop');
            const reader = document.getElementById('qr-reader');
            const feedback = document.getElementById('qr-feedback');
            let scanner = null;

            function onDecoded(text) {
                // Le QR contient l'adresse de scan, ou le jeton seul : le serveur fait la vérification.
                const token = text.trim().split('/').pop();
                scanner.stop().finally(() => { window.location.href = scanBase + '/' + encodeURIComponent(token); });
            }

            start.addEventListener('click', function () {
                if (typeof Html5Qrcode === 'undefined') {
                    feedback.textContent = 'Le scanner n\'a pas pu se charger. Vérifiez la connexion internet.';
                    feedback.classList.remove('hidden');
                    return;
                }
                reader.classList.remove('hidden');
                scanner = new Html5Qrcode('qr-reader');
                scanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: 220 }, onDecoded, () => {})
                    .then(() => { start.classList.add('hidden'); stop.classList.remove('hidden'); })
                    .catch(err => {
                        reader.classList.add('hidden');
                        feedback.textContent = 'Impossible d\'accéder à la caméra : ' + err;
                        feedback.classList.remove('hidden');
                    });
            });

            stop.addEventListener('click', function () {
                if (!scanner) return;
                scanner.stop().then(() => {
                    scanner.clear();
                    reader.classList.add('hidden');
                    start.classList.remove('hidden');
                    stop.classList.add('hidden');
                });
            });
        })();
    </script>
    @endif

    <h2 class="text-sm font-semibold text-gray-500 uppercase tracking-wide">
        {{ $search === '' ? 'Enfants encore présents' : 'Résultats pour « '.$search.' »' }} ({{ $children->count() }})
    </h2>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        @forelse($children as $child)
        @php $attendance = $child->crecheAttendances->first(); @endphp
        <a href="{{ route('app.creche.departure.show', $child) }}" class="bg-white rounded-lg shadow-sm border border-gray-100 p-3 flex items-center gap-3 hover:border-primary">
            <div class="w-14 h-14 shrink-0 rounded-full bg-gray-100 overflow-hidden flex items-center justify-center text-2xl">
                @if($child->photo)
                <img src="{{ route('app.students.photo', $child) }}" alt="" class="w-full h-full object-cover" loading="lazy">
                @else
                👶
                @endif
            </div>
            <div class="min-w-0">
                <div class="font-semibold text-gray-900"><span class="{{ $child?->gender_class }}">{{ $child->first_name }} {{ $child->last_name }}</span></div>
                <div class="text-sm text-gray-500">{{ $child->crecheClass()?->name }}</div>
                <div class="text-xs mt-0.5">
                    @if($attendance?->status === 'present')
                    <span class="text-green-700">Présent(e) depuis {{ $attendance->checked_in_at?->format('H:i') }}</span>
                    @elseif($attendance?->status === 'left')
                    <span class="text-blue-700">Déjà parti(e) à {{ $attendance->checked_out_at?->format('H:i') }}</span>
                    @else
                    <span class="text-gray-400">Pas pointé(e) présent(e) aujourd'hui</span>
                    @endif
                </div>
            </div>
        </a>
        @empty
        <p class="text-gray-500 col-span-full text-center py-8">
            {{ $search === '' ? 'Aucun enfant n\'est présent pour le moment.' : 'Aucun enfant trouvé dans vos groupes.' }}
        </p>
        @endforelse
    </div>
</div>
@endsection
