@extends('layouts.app')

@section('title', 'Admission Élève')
@section('page_title', 'Nouvelle Admission')

@section('content')
@php
    // Prochains numéros réels selon le format de l'école (Paramètres › Personnalisation › Matricules).
    // Indicatifs : le numéro définitif est attribué à l'enregistrement.
    $nextAdmissionNumber = \App\Models\Student::generateAdmissionNumber(session('current_school_id'));
    $nextMatricule = \App\Models\Student::generateMatricule(session('current_school_id'));
@endphp

<div class="max-w-6xl mx-auto">

    <!-- En-tête -->
    <div class="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Admission d'un Élève</h1>
            <p class="text-sm text-gray-500 mt-1">Enregistrez un nouvel élève dans l'établissement.</p>
        </div>
        <a href="{{ route('app.students.index') }}" class="inline-flex items-center text-sm font-medium text-gray-600 hover:text-primary transition">
            <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
            Retour à la liste
        </a>
    </div>

    @if(session('success'))
        <div class="mb-6 bg-green-50 border-l-4 border-green-500 text-green-800 px-4 py-3 rounded">{{ session('success') }}</div>
    @endif

    @if($enrollmentClosed ?? null)
        <div class="mb-6 bg-red-50 border-l-4 border-red-500 text-red-800 px-4 py-4 rounded" role="alert">
            <p class="font-bold">🔒 Inscriptions fermées</p>
            <p class="text-sm mt-1">{{ $enrollmentClosed }}</p>
        </div>
    @endif

    <form action="{{ route('app.students.store') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
        @csrf
        {{-- Période d'inscription close : le formulaire reste consultable mais ne peut pas être envoyé. --}}
        <fieldset @disabled($enrollmentClosed ?? null) class="space-y-6 disabled:opacity-60">

        @include('app.students._partials.validation-errors')

        <!-- Section 1: Informations d'admission -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="bg-gray-50 px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                <h2 class="text-lg font-semibold text-gray-800 flex items-center">
                    <span class="w-8 h-8 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center mr-3 text-sm font-bold">1</span>
                    Informations d'admission
                </h2>
                <button type="button" class="text-sm text-primary hover:text-primary-dark font-medium flex items-center">
                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                    Importer un élève
                </button>
            </div>

            <div class="p-6 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                <!-- Numéro d'admission -->
                <!-- Numéro d'admission (Auto-généré) -->
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                        Numéro Admission
                        <span class="text-xs text-gray-500 font-normal ml-1">(Aperçu)</span>
                    </label>
                    <input type="text" id="admission_number_preview" value="{{ $nextAdmissionNumber }}" readonly
                        class="w-full px-4 py-2.5 bg-gray-100 border border-gray-300 text-gray-600 text-sm rounded-lg cursor-not-allowed"
                        placeholder="Généré côté serveur après sauvegarde">
                    <p class="text-xs text-gray-500 mt-1">Numéro d'admission réel généré au serveur</p>
                </div>

                <!-- Matricule (Auto-généré) -->
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                        Matricule
                        <span class="text-xs text-gray-500 font-normal ml-1">(Aperçu)</span>
                    </label>
                    <input type="text" id="matricule_preview" value="{{ $nextMatricule }}" readonly
                           class="w-full px-4 py-2.5 bg-gray-100 border border-gray-300 text-gray-600 text-sm rounded-lg cursor-not-allowed"
                           placeholder="Généré côté serveur après sauvegarde">
                    <p class="text-xs text-gray-500 mt-1">Matricule réel généré au serveur</p>
                </div>

                @include('app.students._partials.identity-fields', [
                    'classes' => $classes,
                    'requireFamilyChoice' => true,
                    'statusOptionLabel' => 'Inactif (En attente)',
                ])

                <!-- Reçu inscription -->
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                        N° Reçu d'inscription
                    </label>
                    <input type="text" name="receipt_number" id="receipt_number" value="{{ old('receipt_number') }}" readonly
                        class="w-full px-4 py-2.5 bg-gray-100 border border-gray-300 text-gray-600 text-sm rounded-lg cursor-not-allowed"
                        placeholder="Généré automatiquement après sauvegarde">
                </div>
            </div>
        </div>

        <!-- Section 2: Détails du parent tuteur -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="bg-gray-50 px-6 py-4 border-b border-gray-200">
                <h2 class="text-lg font-semibold text-gray-800 flex items-center">
                    <span class="w-8 h-8 rounded-full bg-green-100 text-green-600 flex items-center justify-center mr-3 text-sm font-bold">2</span>
                    Détails du parent tuteur
                </h2>
            </div>

            {{-- Parent déjà enregistré (frère ou sœur d'un enfant inscrit) : reprend toutes ses informations --}}
            <div class="px-6 pt-6">
                <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                    <label for="parent_search" class="block text-sm font-semibold text-blue-900 mb-1.5">
                        🔎 Parent déjà enregistré ? Recherchez-le pour inscrire un frère ou une sœur
                    </label>
                    <input type="search" id="parent_search" autocomplete="off"
                           placeholder="Nom, prénom, téléphone ou email du parent"
                           class="w-full px-4 py-2.5 bg-white border border-blue-300 text-gray-900 text-base rounded-lg focus:ring-2 focus:ring-primary focus:border-primary">
                    <div id="parent_results" class="mt-2 space-y-2"></div>
                    <p id="parent_selected" class="{{ !empty($parentDetails) ? '' : 'hidden' }} mt-2 text-sm font-semibold text-green-800">
                        @if(!empty($parentDetails))
                            ✅ Parent repris : {{ $parentDetails['guardian_last_name'] }} {{ $parentDetails['guardian_first_name'] }} ({{ $parentDetails['guardian_email'] }}). Vérifiez puis complétez les informations de l'enfant.
                        @endif
                    </p>
                </div>
            </div>

            <div class="p-6 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                @include('app.students._partials.father-fields', ['parentDetails' => $parentDetails ?? []])
                <br>

                @include('app.students._partials.mother-fields', ['parentDetails' => $parentDetails ?? []])

                @include('app.students._partials.guardian-fields', [
                    'guardianOccupationLabel' => 'Occupation du gardien',
                    'showGuardianPhoneError' => true,
                ])
            </div>
        </div>

        @include('app.students._partials.address-fields')

        @include('app.students._partials.misc-fields')

        @include('app.students._partials.documents-fields')

        <!-- Boutons d'action -->
        <div class="flex flex-col sm:flex-row justify-end gap-3 sticky bottom-4">
            <a href="{{ route('app.students.index') }}" class="inline-flex justify-center items-center px-6 py-3 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 focus:ring-2 focus:ring-offset-2 focus:ring-gray-200 transition shadow-sm">
                Annuler
            </a>
            <button type="submit" name="action" value="add_sibling" class="inline-flex justify-center items-center px-6 py-3 text-sm font-semibold text-primary bg-white border border-primary rounded-lg hover:bg-blue-50 transition shadow-sm">
                Enregistrer et ajouter un frère ou une sœur
            </button>
            <button type="submit" class="inline-flex justify-center items-center px-8 py-3 text-sm font-semibold text-white bg-primary rounded-lg hover:bg-primary-dark focus:ring-2 focus:ring-offset-2 focus:ring-primary shadow-lg transition transform hover:-translate-y-0.5">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                Sauvegarder
            </button>
        </div>

        </fieldset>
    </form>
</div>

<!-- JavaScript pour les fonctionnalités dynamiques -->
<script>
// 1. Logique pour pré-remplir les champs du gardien si père ou mère est sélectionné
// function toggleGuardianFields() {
//     const guardianType = document.querySelector('input[name="guardian_type"]:checked');
//     if (!guardianType) return;

//     const guardianName = document.querySelector('input[name="guardian_name"]');

//     if (guardianType.value === 'father') {
//         const fatherName = document.querySelector('input[name="father_name"]').value;
//         if (fatherName) guardianName.value = fatherName;
//     } else if (guardianType.value === 'mother') {
//         const motherName = document.querySelector('input[name="mother_name"]').value;
//         if (motherName) guardianName.value = motherName;
//     }
// }

function toggleGuardianFields() {
    const guardianType = document.querySelector('input[name="guardian_type"]:checked').value;
    const guardianFirstName = document.getElementById('guardian_first_name');
    const guardianLastName = document.getElementById('guardian_last_name');

    if (guardianType === 'father') {
        const fatherName = document.querySelector('input[name="father_name"]').value;
        if (fatherName) {
            const names = fatherName.split(' ');
            guardianFirstName.value = names[0] || '';
            guardianLastName.value = names.slice(1).join(' ') || '';
        }
    } else if (guardianType === 'mother') {
        const motherName = document.querySelector('input[name="mother_name"]').value;
        if (motherName) {
            const names = motherName.split(' ');
            guardianFirstName.value = names[0] || '';
            guardianLastName.value = names.slice(1).join(' ') || '';
        }
    }
}

// 2. Logique pour l'adresse actuelle
function toggleAddressFields() {
    const checkbox = document.getElementById('same_guardian_address');
    const currentAddress = document.getElementById('current_address');
    const guardianAddress = document.querySelector('textarea[name="guardian_address"]');

    if (checkbox && currentAddress && guardianAddress) {
        if (checkbox.checked) {
            currentAddress.value = guardianAddress.value;
            currentAddress.readOnly = true;
            currentAddress.classList.add('bg-gray-100');
        } else {
            currentAddress.readOnly = false;
            currentAddress.classList.remove('bg-gray-100');
        }
    }
}

// 3. Logique pour l'adresse permanente
function togglePermanentAddressFields() {
    const checkbox = document.getElementById('same_permanent_address');
    const permanentAddress = document.getElementById('permanent_address');
    const currentAddress = document.getElementById('current_address');

    if (checkbox && permanentAddress && currentAddress) {
        if (checkbox.checked) {
            permanentAddress.value = currentAddress.value;
            permanentAddress.readOnly = true;
            permanentAddress.classList.add('bg-gray-100');
        } else {
            permanentAddress.readOnly = false;
            permanentAddress.classList.remove('bg-gray-100');
        }
    }
}

// 4. Initialisation au chargement de la page
// Les aperçus du numéro d'admission et du matricule sont juste indicatifs.
document.addEventListener('DOMContentLoaded', function() {

    // 5. Glisser-déposer pour les zones de téléchargement de documents
    document.querySelectorAll('.js-file-dropzone').forEach(function (zone) {
        const input = zone.querySelector('input[type="file"]');
        const label = zone.querySelector('.js-file-dropzone-label');
        const errorEl = zone.closest('.js-file-dropzone-container')?.querySelector('.js-file-dropzone-error');
        const defaultText = label ? label.textContent : '';
        const maxSizeBytes = (parseFloat(zone.dataset.maxSizeMb) || 2) * 1024 * 1024;
        const acceptedExt = (zone.dataset.acceptExt || '').split(',').map(function (ext) { return ext.trim().toLowerCase(); });

        function showError(message) {
            if (!errorEl) return;
            errorEl.textContent = message;
            errorEl.classList.remove('hidden');
        }

        function clearError() {
            if (!errorEl) return;
            errorEl.textContent = '';
            errorEl.classList.add('hidden');
        }

        function validateFile(file) {
            const ext = file.name.split('.').pop().toLowerCase();
            if (acceptedExt.length && !acceptedExt.includes(ext)) {
                return `Format non accepté (.${ext}). Formats acceptés : ${acceptedExt.join(', ')}.`;
            }
            if (file.size > maxSizeBytes) {
                const maxMb = (maxSizeBytes / (1024 * 1024)).toFixed(1);
                const fileMb = (file.size / (1024 * 1024)).toFixed(1);
                return `Fichier trop volumineux (${fileMb} Mo). Taille maximale : ${maxMb} Mo.`;
            }
            return null;
        }

        function showSelectedFile() {
            if (!label) return;
            if (input.files.length > 1) {
                label.textContent = `${input.files.length} fichiers sélectionnés`;
            } else if (input.files.length === 1) {
                label.textContent = input.files[0].name;
            } else {
                label.textContent = defaultText;
            }
        }

        function acceptFiles(files) {
            if (!files || !files.length) return;
            const error = validateFile(files[0]);
            if (error) {
                showError(error);
                input.value = '';
                showSelectedFile();
                return;
            }
            clearError();
            input.files = files;
            showSelectedFile();
        }

        ['dragenter', 'dragover'].forEach(function (eventName) {
            zone.addEventListener(eventName, function (e) {
                e.preventDefault();
                e.stopPropagation();
                zone.classList.add('border-primary', 'bg-blue-50');
            });
        });

        ['dragleave', 'drop'].forEach(function (eventName) {
            zone.addEventListener(eventName, function (e) {
                e.preventDefault();
                e.stopPropagation();
                zone.classList.remove('border-primary', 'bg-blue-50');
            });
        });

        zone.addEventListener('drop', function (e) {
            if (!input || !e.dataTransfer || !e.dataTransfer.files.length) return;
            acceptFiles(e.dataTransfer.files);
        });

        if (input) {
            input.addEventListener('change', function () {
                if (!input.files.length) {
                    clearError();
                    showSelectedFile();
                    return;
                }
                const error = validateFile(input.files[0]);
                if (error) {
                    showError(error);
                    input.value = '';
                    showSelectedFile();
                    return;
                }
                clearError();
                showSelectedFile();
            });
        }
    });
});

// Recherche d'un parent déjà enregistré : choisir un résultat recopie père, mère, tuteur et adresses
(function () {
    const input = document.getElementById('parent_search');
    const results = document.getElementById('parent_results');
    const selected = document.getElementById('parent_selected');
    if (!input) return;

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    let timer = null;
    let found = [];

    function fill(details) {
        Object.entries(details).forEach(([name, value]) => {
            if (name === 'guardian_type') {
                const radio = document.querySelector(`input[name="guardian_type"][value="${value || 'other'}"]`);
                if (radio) radio.checked = true;
                return;
            }
            const field = document.querySelector(`[name="${name}"]`);
            if (field && field.type !== 'file') field.value = value ?? '';
        });
    }

    function render() {
        if (!found.length) {
            results.innerHTML = '<p class="text-sm text-gray-600">Aucun parent trouvé. Saisissez ses informations ci-dessous.</p>';
            return;
        }
        results.innerHTML = found.map((p, i) => `
            <button type="button" data-i="${i}" class="w-full text-left bg-white border border-blue-200 hover:border-primary hover:bg-blue-100 rounded-lg px-4 py-3 transition">
                <span class="block font-semibold text-gray-900">${esc(p.name)}</span>
                <span class="block text-sm text-gray-600">${esc(p.phone || '')}${p.phone && p.email ? ' · ' : ''}${esc(p.email || '')}</span>
                <span class="block text-xs text-gray-500 mt-0.5">${p.children.length ? 'Enfant(s) : ' + p.children.map(esc).join(', ') : 'Aucun enfant rattaché'}</span>
            </button>`).join('');
    }

    input.addEventListener('input', () => {
        clearTimeout(timer);
        const q = input.value.trim();
        if (q.length < 2) { results.innerHTML = ''; return; }
        timer = setTimeout(() => {
            fetch("{{ route('app.students.parent-lookup') }}?q=" + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } })
                .then(r => r.ok ? r.json() : [])
                .then(data => { found = data; render(); })
                .catch(() => { results.innerHTML = '<p class="text-sm text-red-600">La recherche a échoué. Réessayez.</p>'; });
        }, 300);
    });

    results.addEventListener('click', e => {
        const btn = e.target.closest('button[data-i]');
        if (!btn) return;
        const parent = found[+btn.dataset.i];
        fill(parent.details);
        results.innerHTML = '';
        input.value = '';
        selected.textContent = `✅ Parent repris : ${parent.name} (${parent.email}). Vérifiez puis complétez les informations de l'enfant.`;
        selected.classList.remove('hidden');
    });
})();
</script>
@endsection