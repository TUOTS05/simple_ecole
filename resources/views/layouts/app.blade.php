<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'EcoleTUO')</title>
    <link rel="icon" type="image/jpeg" href="{{ asset('icons/log.jpg.jpeg') }}">

    <!-- Tailwind CSS (via CDN pour commencer) -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    
    <!-- Configuration Tailwind : couleur principale personnalisable par école -->
    @php
        $currentSchool = session('current_school');
        $primaryColor = \App\Support\SchoolSettings::get($currentSchool, 'identity.primary_color');
        $primaryDark = $primaryColor === '#87CEEB' ? '#5FB3D9' : \App\Support\SchoolSettings::darken($primaryColor);
    @endphp
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'primary': @js($primaryColor),      // Bleu ciel par défaut
                        'primary-dark': @js($primaryDark),
                        'secondary': '#FFF9C4',    // Jaune pastel
                        'accent': '#A5D6A7',       // Vert pastel
                        'danger': '#EF9A9A',       // Rouge pastel
                    }
                }
            }
        }
    </script>
    
    <style>
        /* Adaptation aux petits écrans, commune à tous les espaces */
        .app-main img, .app-main video, .app-main iframe { max-width: 100%; }
        .app-main input, .app-main select, .app-main textarea { max-width: 100%; }
        .app-main .table-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; max-width: 100%; }
        /* Noms des élèves selon le sexe (couleur des garçons choisie par l'école) */
        .gender-f { color: {{ \App\Support\SchoolSettings::GIRL_COLOR }} !important; }
        .gender-m { color: {{ \App\Support\SchoolSettings::boyColor($currentSchool) }} !important; }
        @media (max-width: 639.98px) {
            /* Évite le zoom automatique d'iOS sur les champs (police < 16 px) */
            .app-main input:not([type=checkbox]):not([type=radio]), .app-main select, .app-main textarea { font-size: 16px; }
        }
    </style>
    @stack('styles')
    @include('components.numeric-guard-script')
</head>
<body class="bg-gray-50">
    <div class="flex h-screen overflow-hidden" style="height: 100vh; height: 100dvh;">
        
        
        <!-- SIDEBAR -->
        @include('components.sidebar')
        
        <!-- CONTENU PRINCIPAL -->
        <div class="flex-1 min-w-0 flex flex-col overflow-hidden">
            @include('components.trial-banner')
            
            <!-- HEADER -->
            @include('components.header')
            
            <!-- ZONE DE CONTENU -->
            <main class="app-main flex-1 overflow-y-auto overflow-x-hidden p-3 sm:p-4 lg:p-6">
                @yield('content')
            </main>
            
        </div>
    </div>
    
    <script>
        // Filet de sécurité : tout tableau qui n'est pas déjà dans un conteneur défilant est
        // placé dans un bloc à défilement horizontal, pour qu'il ne déborde jamais de l'écran.
        (function () {
            function wrapTables(root) {
                root.querySelectorAll('.app-main table').forEach(function (table) {
                    for (var el = table.parentElement; el && !el.classList.contains('app-main'); el = el.parentElement) {
                        var ox = getComputedStyle(el).overflowX;
                        if (ox === 'auto' || ox === 'scroll') return;
                    }
                    var wrapper = document.createElement('div');
                    wrapper.className = 'table-scroll';
                    table.parentNode.insertBefore(wrapper, table);
                    wrapper.appendChild(table);
                });
            }
            document.addEventListener('DOMContentLoaded', function () { wrapTables(document); });
        })();
    </script>
    @stack('scripts')
</body>
</html>