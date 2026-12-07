<!-- Header -->
<header class="h-16 flex-shrink-0 bg-white shadow-md border-b-4 border-primary flex items-center justify-between gap-3 px-3 sm:px-6">

    <div class="flex items-center gap-2 min-w-0">
        {{-- Ouvre le menu latéral (téléphone et tablette uniquement). L'en-tête n'est dans aucun
             composant Alpine : un @click y resterait sans effet, d'où l'événement natif. --}}
        <button type="button" onclick="window.dispatchEvent(new CustomEvent('toggle-sidebar'))" class="lg:hidden -ml-1 p-2 rounded-lg text-gray-600 hover:bg-gray-100 focus:outline-none" title="Menu" aria-label="Ouvrir le menu">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
            </svg>
        </button>

        <!-- Titre de la page -->
        <h2 class="text-base sm:text-xl font-semibold text-gray-800 truncate">
            @yield('page_title', 'Dashboard')
        </h2>
    </div>

    <!-- Infos utilisateur -->
    <div class="flex items-center gap-4 flex-shrink-0">

        {{-- AFFICHAGE DU NOM DE L'ÉCOLE --}}
        @if(session('current_school'))
        @php
        // On vérifie si c'est un objet ou un tableau pour éviter l'erreur "Attempt to read property on array"
        $school = session('current_school');
        $schoolName = is_object($school) ? $school->name : ($school['name'] ?? 'École inconnue');
        @endphp

        <div class="hidden xl:flex items-center space-x-2 min-w-0">
            <span class="text-sm text-gray-600">École :</span>
            <span class="font-semibold text-primary truncate max-w-[14rem]" title="{{ $schoolName }}">
                {{ $schoolName }}
            </span>
        </div>
        @endif

        {{-- AFFICHAGE DE L'ANNÉE SCOLAIRE ACTIVE --}}
        @if(session('current_school_year'))
        <div class="hidden md:flex items-center space-x-2">
            <span class="text-sm text-gray-600">Année :</span>
            <span class="font-semibold text-primary whitespace-nowrap">
                {{ session('current_school_year')->name }}
            </span>
        </div>
        @endif

        <!-- Avatar + Nom -->
        <div class="flex items-center space-x-3">
            <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-full bg-primary flex items-center justify-center text-white font-bold flex-shrink-0" title="{{ auth()->user()->first_name }} {{ auth()->user()->last_name }}">
                {{ strtoupper(substr(auth()->user()->first_name, 0, 1)) }}
            </div>
            <div class="hidden sm:block">
                <div class="text-sm font-semibold text-gray-800 whitespace-nowrap">
                    {{ auth()->user()->first_name }} {{ auth()->user()->last_name }}
                </div>
                <div class="text-xs text-gray-500">
                    @if(auth()->user()->isSuperAdmin())
                    Super Admin
                    @else
                    {{ \App\Support\Permissions::roleLabel(auth()->user()->role) }}
                    @endif
                </div>
            </div>
        </div>

    </div>

</header>
