@extends('layouts.app')

@section('title', 'Nouveau Paiement')
@section('page_title', 'Nouveau Paiement')

@section('content')
    <div class="max-w-6xl mx-auto">
        
        <!-- En-tête -->
        <div class="bg-gradient-to-r from-primary to-primary-dark text-white rounded-lg shadow-lg p-6 mb-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-3xl font-bold mb-2">💰 Enregistrer un paiement</h1>
                    <p class="opacity-90">Suivez les étapes pour enregistrer un paiement</p>
                </div>
                <div class="text-right">
                    <p class="text-sm opacity-75">Date du jour</p>
                    <p class="text-2xl font-bold">{{ now()->format('d/m/Y') }}</p>
                </div>
            </div>
        </div>

        @if($cashBlocked)
            <div class="bg-red-50 border-l-4 border-red-500 text-red-800 px-4 py-4 rounded mb-6" role="alert">
                <p class="font-bold">🔒 Encaissement impossible pour l'instant</p>
                <p class="text-sm mt-1">{{ $cashBlocked }}
                    <a href="{{ route('app.cash.index') }}" class="underline font-semibold">Aller à la caisse</a></p>
            </div>
        @endif

        @if ($errors->any())
            <div class="bg-red-100 border-l-4 border-red-500 text-red-700 px-4 py-3 rounded mb-6">
                <p class="font-bold">❌ Erreurs lors de l'enregistrement :</p>
                <ul class="list-disc list-inside mt-2">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form id="payment-form" action="{{ route('app.payments.store') }}" method="POST">
            @csrf
            <input type="hidden" name="student_id" id="selected_student_id">

            <!-- ═══════════════════════════════════════════════════════════════ -->
            <!-- SECTION 1 : IDENTIFICATION DE L'ÉLÈVE -->
            <!-- ═══════════════════════════════════════════════════════════════ -->
            <div class="bg-white rounded-lg shadow-lg p-6 mb-6 border-l-4 border-primary">

                <div class="flex items-center mb-6">
                    <div class="bg-primary text-white rounded-full w-10 h-10 flex items-center justify-center font-bold text-lg mr-3">1</div>
                    <h2 class="text-2xl font-bold text-gray-800">Identification de l'élève</h2>
                </div>

                <!-- Recherche par matricule : seul l'élève trouvé est affiché, avec toutes ses échéances -->
                <div class="bg-gray-50 p-4 rounded-lg border-2 border-gray-200">
                    <label for="matricule_search" class="flex items-center text-sm font-semibold text-gray-800 mb-2">
                        <span class="mr-2">🔎</span> Matricule de l'élève *
                    </label>
                    <div class="flex flex-col sm:flex-row gap-3">
                        <input type="text" id="matricule_search" autocomplete="off" autofocus placeholder="Ex. : MAT-2026-0012"
                               class="flex-1 px-4 py-3 border-2 border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-primary text-base">
                        <button type="button" id="matricule_search_btn" onclick="searchByMatricule()"
                                class="px-6 py-3 bg-primary hover:bg-primary-dark text-white rounded-lg font-semibold transition">
                            Rechercher
                        </button>
                    </div>
                    <p id="matricule_search_msg" class="text-sm mt-2 text-gray-500">Saisissez le matricule : la fiche de l'élève et toutes ses échéances impayées s'affichent, années antérieures comprises.</p>
                </div>

                <!-- Fiche de l'élève (remplie par JavaScript) -->
                <div id="student-card" class="hidden mt-6"></div>

                <!-- Échéances impayées de l'élève, toutes années confondues (remplies par JavaScript) -->
                <div id="installments-container" class="hidden mt-6"></div>

            </div>

            <!-- ═══════════════════════════════════════════════════════════════ -->
            <!-- SECTION 2 : DÉTAILS DU PAIEMENT -->
            <!-- ═══════════════════════════════════════════════════════════════ -->
            <div class="bg-white rounded-lg shadow-lg p-6 mb-6 border-l-4 border-accent">
                <div class="flex items-center mb-6">
                    <div class="bg-accent text-white rounded-full w-10 h-10 flex items-center justify-center font-bold text-lg mr-3">2</div>
                    <h2 class="text-2xl font-bold text-gray-800">Détails du paiement</h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Montant -->
                    <div class="md:col-span-2">
                        <label for="amount_to_pay" class="flex items-center text-sm font-semibold text-gray-700 mb-2">
                            <span class="mr-2">💰</span> Montant versé (FCFA) *
                        </label>
                        <input type="number" name="amount" id="amount_to_pay" value="{{ old('amount') }}" required min="1" step="1"
                               placeholder="Se remplit avec le total des échéances cochées"
                               class="w-full md:w-1/2 px-4 py-3 border-2 border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-primary text-lg font-bold bg-gray-50">
                        <p class="text-xs text-gray-500 mt-1">Le montant est réparti sur les échéances cochées, de la plus ancienne à la plus lointaine. Réduisez-le pour un paiement partiel ; cochez des échéances à venir pour un paiement par avance.</p>
                        <div id="allocation_preview" class="hidden mt-3 text-sm border rounded-lg px-4 py-3"></div>
                    </div>

                    <!-- Date de paiement -->
                    <div>
                        <label class="flex items-center text-sm font-semibold text-gray-700 mb-2">
                            <span class="mr-2">📆</span> Date de paiement
                        </label>
                        {{-- Verrouillée sur le jour : le paiement entre dans la caisse du jour --}}
                        <input type="text" value="{{ now()->format('d/m/Y') }}" readonly tabindex="-1"
                               class="w-full px-4 py-3 border-2 border-gray-200 rounded-lg bg-gray-100 text-gray-700 font-semibold cursor-not-allowed">
                        <p class="text-xs text-gray-500 mt-1">Un paiement est toujours daté du jour de son encaissement (caisse du jour).</p>
                    </div>

                    <!-- Méthode de paiement -->
                    <div>
                        <label class="flex items-center text-sm font-semibold text-gray-700 mb-2">
                            <span class="mr-2">🏦</span> Méthode de paiement *
                        </label>
                        <select name="payment_method" required
                                class="w-full px-4 py-3 border-2 border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-primary">
                            <option value="">-- Sélectionner --</option>
                            <option value="cash" {{ old('payment_method') == 'cash' ? 'selected' : '' }}>💵 Espèces</option>
                            <option value="check" {{ old('payment_method') == 'check' ? 'selected' : '' }}>📄 Chèque</option>
                            <option value="transfer" {{ old('payment_method') == 'transfer' ? 'selected' : '' }}>🏦 Virement bancaire</option>
                            <option value="mobile_money" {{ old('payment_method') == 'mobile_money' ? 'selected' : '' }}>📱 Mobile Money</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- ═══════════════════════════════════════════════════════════════ -->
            <!-- SECTION 3 : INFORMATIONS COMPLÉMENTAIRES -->
            <!-- ═══════════════════════════════════════════════════════════════ -->
            <div class="bg-white rounded-lg shadow-lg p-6 mb-6 border-l-4 border-secondary">
                <div class="flex items-center mb-6">
                    <div class="bg-secondary text-gray-800 rounded-full w-10 h-10 flex items-center justify-center font-bold text-lg mr-3">3</div>
                    <h2 class="text-2xl font-bold text-gray-800">Informations complémentaires</h2>
                    <span class="ml-3 text-sm text-gray-500">(Optionnel)</span>
                </div>
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="flex items-center text-sm font-semibold text-gray-700 mb-2">
                            <span class="mr-2">🔖</span> Référence
                        </label>
                        <input type="text" name="reference" value="{{ old('reference') }}" 
                               placeholder="Numéro de reçu, numéro de transaction..."
                               class="w-full px-4 py-3 border-2 border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-primary">
                    </div>
                    
                    <div>
                        <label class="flex items-center text-sm font-semibold text-gray-700 mb-2">
                            <span class="mr-2">📝</span> Notes
                        </label>
                        <textarea name="notes" rows="3"
                                  class="w-full px-4 py-3 border-2 border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-primary"
                                  placeholder="Observations optionnelles...">{{ old('notes') }}</textarea>
                    </div>
                </div>
            </div>
            
            <!-- ═══════════════════════════════════════════════════════════════ -->
            <!-- BOUTONS D'ACTION -->
            <!-- ═══════════════════════════════════════════════════════════════ -->
            <div class="bg-white rounded-lg shadow-lg p-6 border-l-4 border-gray-400">
                <div class="flex justify-between items-center">
                    <a href="{{ route('app.payments.index') }}" 
                       class="flex items-center text-gray-600 hover:text-gray-800 font-semibold transition">
                        <span class="mr-2">←</span> Annuler et retourner à la liste
                    </a>
                    
                    <button type="submit" 
                            class="bg-gradient-to-r from-primary to-primary-dark hover:from-primary-dark hover:to-primary text-white px-8 py-4 rounded-lg font-bold text-lg shadow-lg transition transform hover:scale-105">
                        💾 Enregistrer le paiement
                    </button>
                </div>
            </div>
            
        </form>
    </div>
    
    <!-- ═══════════════════════════════════════════════════════════════ -->
    <!-- JAVASCRIPT DYNAMIQUE -->
    <!-- ═══════════════════════════════════════════════════════════════ -->
    <script>
    // Élève à charger d'office (bouton « Payer » ou retour après une erreur de saisie)
    const prefill = {{ \Illuminate\Support\Js::from([
        'student_id' => old('student_id') ? (int) old('student_id') : ($selectedStudentId ? (int) $selectedStudentId : null),
        'enrollment_id' => $selectedEnrollmentId ? (int) $selectedEnrollmentId : null,
        'type' => $selectedPaymentType,
        'installment_ids' => array_map('intval', (array) old('installment_ids', [])),
        'amount' => old('amount'),
    ]) }};
    const lookupUrl = {{ \Illuminate\Support\Js::from(route('app.payments.lookup')) }};

    let installments = [];   // échéances impayées de l'élève affiché, de la plus ancienne à la plus lointaine
    let keepAmount = null;   // montant à conserver au premier affichage (retour après erreur)

    const fmt = v => new Intl.NumberFormat('fr-FR').format(v) + ' FCFA';
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const el = id => document.getElementById(id);

    // 1. Recherche : par matricule saisi, ou par identifiant quand l'élève est pré-sélectionné
    function searchByMatricule() {
        const matricule = el('matricule_search').value.trim();
        if (!matricule) { el('matricule_search').focus(); return; }
        loadStudent('matricule=' + encodeURIComponent(matricule));
    }

    function loadStudent(query) {
        const msg = el('matricule_search_msg');
        msg.className = 'text-sm mt-2 text-gray-500';
        msg.textContent = '⏳ Recherche en cours...';
        resetStudent();

        return fetch(lookupUrl + '?' + query, { headers: { 'Accept': 'application/json' } })
            .then(r => r.json().then(data => ({ ok: r.ok, data })))
            .then(({ ok, data }) => {
                if (!ok) {
                    msg.className = 'text-sm mt-2 text-red-600 font-semibold';
                    msg.textContent = '❌ ' + (data.message || 'Élève introuvable.');
                    return;
                }
                msg.className = 'text-sm mt-2 text-green-700 font-semibold';
                msg.textContent = '✅ ' + data.student.name + ' : fiche et échéances affichées ci-dessous.';
                el('matricule_search').value = data.student.matricule || '';
                showStudent(data);
            })
            .catch(() => {
                msg.className = 'text-sm mt-2 text-red-600 font-semibold';
                msg.textContent = '❌ La recherche a échoué. Réessayez.';
            });
    }

    function resetStudent() {
        installments = [];
        el('selected_student_id').value = '';
        el('student-card').classList.add('hidden');
        el('student-card').innerHTML = '';
        el('installments-container').classList.add('hidden');
        el('installments-container').innerHTML = '';
        el('amount_to_pay').value = '';
        updateAllocation();
    }

    // 2. Fiche de l'élève + toutes ses échéances impayées
    function showStudent(data) {
        const s = data.student;
        installments = data.installments;
        el('selected_student_id').value = s.id;

        const info = (label, value) => value ? `<p><span class="text-gray-500">${label} :</span> <span class="font-semibold text-gray-800">${esc(value)}</span></p>` : '';
        const contact = (label, name, phone) => (name || phone) ? info(label, [name, phone].filter(Boolean).join(' — ')) : '';
        const statuses = { active: 'Actif', inactive: 'Inactif', pending: 'En attente', graduated: 'Diplômé', transferred: 'Transféré' };
        const genders = { M: 'Garçon', F: 'Fille', male: 'Garçon', female: 'Fille' };
        const photo = s.photo_url
            ? `<img src="${esc(s.photo_url)}" alt="" onerror="this.remove()" class="w-20 h-20 rounded-lg object-cover border border-gray-200 flex-shrink-0">`
            : '';
        const total = (label, value, cls) => `
            <div class="rounded-lg p-3 ${cls}">
                <p class="text-xs">${label}</p>
                <p class="text-lg font-bold whitespace-nowrap">${fmt(value)}</p>
            </div>`;

        el('student-card').innerHTML = `
            <div class="bg-white border-2 border-primary rounded-lg p-5">
                <div class="flex flex-col sm:flex-row gap-4">
                    ${photo}
                    <div class="flex-1 min-w-0">
                        <p class="text-xl font-bold text-gray-900">${esc(s.name)}</p>
                        <p class="text-sm text-gray-600 mb-3">Matricule <span class="font-semibold">${esc(s.matricule || '—')}</span></p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-1 text-sm">
                            ${info('Classe', [s.class, s.year].filter(Boolean).join(' — '))}
                            ${info('Statut', statuses[s.status] || s.status)}
                            ${info('Sexe', genders[s.gender] || s.gender)}
                            ${info('Né(e) le', s.birth_date)}
                            ${contact('Père', s.father_name, s.father_phone)}
                            ${contact('Mère', s.mother_name, s.mother_phone)}
                            ${contact('Tuteur', s.guardian_name, s.guardian_phone)}
                            ${info('Adresse', s.address)}
                        </div>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-4">
                    ${total('Reste à payer (toutes échéances)', data.totals.remaining, 'bg-gray-50 text-gray-800')}
                    ${total('Dont déjà exigible', data.totals.due, 'bg-orange-50 text-orange-900')}
                    ${total('Dont années antérieures', data.totals.prior_years, 'bg-red-50 text-red-800')}
                </div>
            </div>`;
        el('student-card').classList.remove('hidden');

        const container = el('installments-container');
        container.classList.remove('hidden');

        if (installments.length === 0) {
            container.innerHTML = `
                <div class="bg-green-50 p-4 rounded-lg border-2 border-green-200 text-center">
                    <p class="text-sm font-bold text-green-800">✅ ${esc(s.name)} n'a aucune échéance impayée.</p>
                </div>`;
            return;
        }

        const rows = installments.map((inst, index) => {
            const badge = inst.prior_year
                ? '<span class="inline-block text-xs font-semibold bg-red-100 text-red-800 rounded px-2 py-0.5">Année antérieure</span>'
                : (inst.due
                    ? '<span class="inline-block text-xs font-semibold bg-orange-100 text-orange-800 rounded px-2 py-0.5">Exigible</span>'
                    : '<span class="inline-block text-xs font-semibold bg-blue-100 text-blue-800 rounded px-2 py-0.5">À venir — par avance</span>');
            const paid = inst.paid_amount > 0 ? `<p class="text-xs text-orange-600">Déjà payé : ${fmt(inst.paid_amount)}</p>` : '';

            return `
                <label class="flex items-center justify-between gap-4 p-4 bg-white border border-blue-200 rounded-lg cursor-pointer hover:bg-blue-100 hover:border-blue-400 transition shadow-sm">
                    <div class="flex items-center min-w-0">
                        <input type="checkbox" name="installment_ids[]" value="${inst.id}" data-index="${index}"
                               class="installment-checkbox w-5 h-5 text-primary border-gray-300 rounded focus:ring-primary flex-shrink-0"
                               onchange="onSelectionChange()">
                        <div class="ml-4 min-w-0">
                            <p class="text-sm font-bold text-gray-800">${esc(inst.description)} ${badge}</p>
                            <p class="text-xs text-gray-500">${esc([inst.year, inst.class].filter(Boolean).join(' — '))} · Échéance le <span class="font-semibold">${esc(inst.due_date || '—')}</span></p>
                        </div>
                    </div>
                    <div class="text-right flex-shrink-0">
                        <p class="text-xs text-gray-500">sur ${fmt(inst.amount)}</p>
                        ${paid}
                        <p class="text-sm font-bold text-red-600 whitespace-nowrap">Reste : ${fmt(inst.remaining)}</p>
                    </div>
                </label>`;
        }).join('');

        container.innerHTML = `
            <div class="bg-blue-50 p-6 rounded-lg border-2 border-blue-200">
                <h3 class="font-bold text-blue-900 mb-1 flex items-center text-lg">
                    <span class="mr-2">📅</span> Échéances impayées de ${esc(s.name)}
                </h3>
                <p class="text-sm text-blue-900 mb-4">Cochez les échéances à régler. Cochez aussi des échéances à venir pour un paiement par avance.</p>
                <div class="flex flex-wrap gap-2 mb-4">
                    <button type="button" onclick="checkWhere(i => i.due)" class="px-3 py-1.5 text-sm font-semibold bg-white border border-blue-300 text-blue-900 rounded-lg hover:bg-blue-100">Échéances exigibles</button>
                    <button type="button" onclick="checkWhere(() => true)" class="px-3 py-1.5 text-sm font-semibold bg-white border border-blue-300 text-blue-900 rounded-lg hover:bg-blue-100">Tout solder (paiement total par avance)</button>
                    <button type="button" onclick="checkWhere(() => false)" class="px-3 py-1.5 text-sm font-semibold bg-white border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-100">Tout décocher</button>
                </div>
                <div class="space-y-3">${rows}</div>
            </div>`;

        applyDefaultSelection();
    }

    // 3. Échéances cochées au départ
    function applyDefaultSelection() {
        let wanted;
        if (prefill.installment_ids.length) {
            // Retour après une erreur : on retrouve la saisie
            wanted = i => prefill.installment_ids.includes(i.id);
            keepAmount = prefill.amount;
            prefill.installment_ids = [];
        } else {
            const scope = prefill.enrollment_id ? installments.filter(i => i.enrollment_id === prefill.enrollment_id) : installments;
            let first = null;
            if (prefill.type) {
                // « Payer l'inscription » / « Payer la scolarité » : première échéance de ce type
                const wantRegistration = prefill.type === 'registration';
                first = scope.find(i => (i.type === 'registration') === wantRegistration) || null;
            }
            if (first) {
                wanted = i => i === first;
            } else if (scope.some(i => i.due)) {
                // Par défaut : tout ce qui est déjà exigible, arriérés compris
                wanted = i => i.due && scope.includes(i);
            } else {
                const next = scope[0] || installments[0];
                wanted = i => i === next;
            }
            prefill.enrollment_id = null;
            prefill.type = null;
        }
        checkWhere(wanted);
    }

    const checkboxes = () => Array.from(document.querySelectorAll('.installment-checkbox'));
    const selected = () => checkboxes().filter(cb => cb.checked).map(cb => installments[cb.dataset.index]);
    const selectedTotal = () => selected().reduce((sum, i) => sum + i.remaining, 0);

    function checkWhere(predicate) {
        checkboxes().forEach(cb => { cb.checked = !!predicate(installments[cb.dataset.index]); });
        onSelectionChange();
    }

    // Le montant suit le total des échéances cochées ; il reste modifiable (paiement partiel)
    function onSelectionChange() {
        const total = selectedTotal();
        el('amount_to_pay').value = keepAmount !== null && keepAmount !== '' ? keepAmount : (total > 0 ? total : '');
        keepAmount = null;
        updateAllocation();
    }

    // Montant supérieur aux échéances cochées : on coche les suivantes jusqu'à le couvrir (avance)
    function extendToCover() {
        const amount = parseFloat(el('amount_to_pay').value) || 0;
        let total = selectedTotal();
        checkboxes().forEach(cb => {
            if (!cb.checked && total < amount) {
                cb.checked = true;
                total += installments[cb.dataset.index].remaining;
            }
        });
        updateAllocation();
    }

    // 4. Aperçu de la répartition du montant, avant l'enregistrement
    function updateAllocation() {
        const box = el('allocation_preview');
        const amount = parseFloat(el('amount_to_pay').value);
        const chosen = selected();
        if (!chosen.length || !amount || amount <= 0) {
            box.classList.add('hidden');
            return;
        }

        const total = chosen.reduce((sum, i) => sum + i.remaining, 0);
        box.classList.remove('hidden');

        if (amount > total) {
            const canExtend = installments.reduce((sum, i) => sum + i.remaining, 0) >= amount;
            box.className = 'mt-3 text-sm border rounded-lg px-4 py-3 bg-red-50 border-red-200 text-red-800';
            box.innerHTML = `<p class="font-semibold">❌ Le montant dépasse le reste dû des échéances cochées (${fmt(total)}).</p>`
                + (canExtend
                    ? `<button type="button" onclick="extendToCover()" class="mt-2 px-3 py-1.5 font-semibold bg-white border border-red-300 rounded-lg hover:bg-red-100">Reporter l'excédent sur les échéances suivantes (paiement par avance)</button>`
                    : `<p class="mt-1">Il dépasse même tout ce que l'élève doit encore (${fmt(installments.reduce((sum, i) => sum + i.remaining, 0))}).</p>`);
            return;
        }

        let left = amount;
        const lines = chosen.map(inst => {
            const paid = Math.min(left, inst.remaining);
            left -= paid;
            const label = esc(inst.description) + (inst.year ? ` <span class="text-gray-500">(${esc(inst.year)})</span>` : '');
            const advance = inst.due ? '' : ' <span class="font-semibold text-blue-800">par avance</span>';
            if (paid <= 0) return `<li>⏸️ ${label} : non couverte par ce montant, elle reste due en entier (${fmt(inst.remaining)}).</li>`;
            if (paid < inst.remaining) return `<li>⚠️ ${label} : paiement partiel${advance} de ${fmt(paid)}, il restera ${fmt(inst.remaining - paid)}.</li>`;
            return `<li>✅ ${label} : soldée${advance} (${fmt(paid)}).</li>`;
        });

        const partial = amount < total;
        box.className = 'mt-3 text-sm border rounded-lg px-4 py-3 ' + (partial ? 'bg-orange-50 border-orange-200 text-orange-900' : 'bg-green-50 border-green-200 text-green-900');
        box.innerHTML = `<p class="font-semibold mb-1">Répartition des ${fmt(amount)} :</p><ul class="space-y-1">${lines.join('')}</ul>`;
    }

    el('matricule_search').addEventListener('keydown', function(e) {
        if (e.key === 'Enter') { e.preventDefault(); searchByMatricule(); }
    });
    el('amount_to_pay').addEventListener('input', updateAllocation);

    // 5. Validation avant soumission
    el('payment-form').addEventListener('submit', function(e) {
        const amount = parseFloat(el('amount_to_pay').value);
        const stop = message => { e.preventDefault(); alert('❌ ' + message); return false; };

        if (!el('selected_student_id').value) return stop('Recherchez d\'abord l\'élève par son matricule.');
        if (!selected().length) return stop('Cochez au moins une échéance à régler.');
        if (!amount || amount <= 0) return stop('Le montant doit être supérieur à 0.');
        if (amount > selectedTotal()) return stop('Le montant dépasse le reste dû des échéances cochées. Cochez les échéances suivantes pour un paiement par avance.');
        if (!document.querySelector('select[name="payment_method"]').value) return stop('Veuillez sélectionner une méthode de paiement.');

        return true;
    });

    // 6. Initialisation : élève pré-sélectionné ou saisie à retrouver
    document.addEventListener('DOMContentLoaded', function() {
        if (prefill.student_id) {
            loadStudent('student_id=' + prefill.student_id);
        }
    });
</script>
@endsection
