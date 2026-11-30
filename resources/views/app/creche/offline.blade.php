<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Crèche — mode hors ligne</title>
    {{-- Page autonome : aucun fichier externe, pour fonctionner sans réseau. --}}
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f3f4f6; color: #111827; }
        header { background: #111827; color: #fff; padding: 12px 16px; position: sticky; top: 0; z-index: 5; }
        header h1 { font-size: 16px; margin: 0; }
        .bar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 8px; font-size: 13px; }
        .pill { padding: 3px 10px; border-radius: 999px; font-weight: 600; }
        .on { background: #16a34a; } .off { background: #dc2626; }
        main { padding: 12px; max-width: 760px; margin: 0 auto; }
        select, input, textarea, button { font: inherit; }
        .btn { border: 0; border-radius: 10px; padding: 10px 14px; font-weight: 600; cursor: pointer; }
        .primary { background: #0ea5e9; color: #fff; } .ghost { background: #fff; border: 1px solid #d1d5db; } .green { background: #16a34a; color: #fff; }
        .card { background: #fff; border-radius: 12px; padding: 12px; margin-bottom: 10px; box-shadow: 0 1px 2px rgba(0,0,0,.06); }
        .child { display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; }
        .name { font-weight: 700; } .muted { color: #6b7280; font-size: 13px; } .alert { color: #b91c1c; font-size: 12px; font-weight: 600; }
        .actions { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
        .actions button { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 10px; font-size: 14px; }
        dialog { border: 0; border-radius: 14px; width: min(94vw, 440px); padding: 16px; }
        dialog label { display: block; font-size: 13px; color: #374151; margin: 10px 0 4px; }
        dialog input, dialog select, dialog textarea { width: 100%; padding: 10px; border: 1px solid #d1d5db; border-radius: 8px; }
        .problems li { margin-bottom: 4px; }
        .notice { background: #fef3c7; border: 1px solid #fcd34d; border-radius: 10px; padding: 10px; font-size: 13px; margin-bottom: 10px; }
    </style>
</head>
<body>
<header>
    <h1>🍼 Crèche — mode hors ligne</h1>
    <div class="bar">
        <span id="net" class="pill off">…</span>
        <span id="pending">0 saisie(s) en attente</span>
        <span id="last" class="muted" style="color:#d1d5db"></span>
        <button id="sync" class="btn primary" style="padding:6px 12px">Synchroniser</button>
        <a href="{{ route('app.creche.journal') }}" style="color:#93c5fd;margin-left:auto">Retour au mode connecté</a>
    </div>
</header>

<main>
    <div class="notice">
        Les saisies sont gardées sur cet appareil et envoyées dès que le réseau revient.
        Le <strong>départ</strong> d'un enfant se fait toujours en ligne : la personne doit être vérifiée dans la liste à jour.
    </div>
    <div id="problems" class="card" style="display:none">
        <strong>Saisies refusées par le serveur</strong>
        <ul id="problem-list" class="problems muted"></ul>
        <button class="btn ghost" onclick="clearProblems()">Effacer</button>
    </div>
    <div class="card">
        <label class="muted" for="group">Groupe</label>
        <select id="group" style="width:100%;padding:10px;border:1px solid #d1d5db;border-radius:8px"></select>
    </div>
    <div id="children"></div>
</main>

<dialog id="dialog">
    <form id="form" method="dialog">
        <h2 id="dialog-title" style="margin:0 0 4px;font-size:17px"></h2>
        <div id="fields"></div>
        <div style="display:flex;gap:8px;margin-top:16px">
            <button type="submit" class="btn green" style="flex:1">Enregistrer</button>
            <button type="button" class="btn ghost" onclick="dialog.close()">Annuler</button>
        </div>
    </form>
</dialog>

<script>
(function () {
    const DATA_URL = @json(route('app.creche.offline.data'));
    const SYNC_URL = @json(route('app.creche.offline.sync'));
    const STORE = { data: 'creche-offline-data', queue: 'creche-offline-queue', device: 'creche-offline-device', problems: 'creche-offline-problems', last: 'creche-offline-last-sync', group: 'creche-offline-group' };
    const LABELS = { arrival: '✓ Arrivée', absence: 'Absent', bottle: '🍼 Biberon', meal: '🍽️ Repas', snack: '🍪 Goûter', sleep: '😴 Sieste', diaper: '🧷 Change', hygiene: '🧼 Hygiène', activity: '🎨 Activité', observation: '📝 Observation' };

    const load = (key, fallback) => { try { return JSON.parse(localStorage.getItem(key)) ?? fallback; } catch (e) { return fallback; } };
    const save = (key, value) => localStorage.setItem(key, JSON.stringify(value));
    const uuid = () => (crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => { const r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16); }));
    const pad = n => String(n).padStart(2, '0');
    const today = () => { const d = new Date(); return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`; };
    const now = () => { const d = new Date(); return `${pad(d.getHours())}:${pad(d.getMinutes())}`; };
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

    if (!localStorage.getItem(STORE.device)) localStorage.setItem(STORE.device, uuid());
    const deviceId = localStorage.getItem(STORE.device);
    let data = load(STORE.data, null);
    let syncing = false;

    // ---------- Affichage ----------
    function render() {
        const net = document.getElementById('net');
        net.textContent = navigator.onLine ? '🟢 En ligne' : '🔴 Hors ligne';
        net.className = 'pill ' + (navigator.onLine ? 'on' : 'off');
        document.getElementById('pending').textContent = load(STORE.queue, []).length + ' saisie(s) en attente';
        const last = localStorage.getItem(STORE.last);
        document.getElementById('last').textContent = last ? 'dernière synchronisation ' + last : '';

        const problems = load(STORE.problems, []);
        document.getElementById('problems').style.display = problems.length ? 'block' : 'none';
        document.getElementById('problem-list').innerHTML = problems.map(p => `<li>${esc(p)}</li>`).join('');

        const list = document.getElementById('children');
        if (!data) {
            list.innerHTML = '<div class="card">Ouvrez cette page une première fois avec du réseau pour charger votre groupe.</div>';
            return;
        }
        const select = document.getElementById('group');
        const current = Number(localStorage.getItem(STORE.group)) || data.groups[0]?.id;
        select.innerHTML = data.groups.map(g => `<option value="${g.id}" ${g.id === current ? 'selected' : ''}>${esc(g.name)}</option>`).join('');

        const children = data.children.filter(c => c.group_id === current);
        list.innerHTML = children.map(c => {
            const status = { present: 'présent(e)', left: 'parti(e)', absent: 'absent(e)', absent_justified: 'absence justifiée' }[c.status] || 'attendu(e)';
            const buttons = [];
            if (data.can_attend && !['present'].includes(c.status)) buttons.push('arrival');
            if (data.can_attend && !c.status) buttons.push('absence');
            if (data.can_write) buttons.push('bottle', 'meal', 'snack', 'sleep', 'diaper', 'hygiene', 'activity', 'observation');
            return `<div class="card"><div class="child"><div><div class="name">${esc(c.first_name)} ${esc(c.last_name)}</div>
                <div class="muted">${status}</div>${c.alert ? `<div class="alert">⚠ ${esc(c.alert)}</div>` : ''}</div></div>
                <div class="actions">${buttons.map(t => `<button onclick="openForm('${t}', ${c.id})">${LABELS[t]}</button>`).join('')}</div></div>`;
        }).join('') || '<div class="card muted">Aucun enfant dans ce groupe.</div>';
    }

    document.getElementById('group').addEventListener('change', e => { localStorage.setItem(STORE.group, e.target.value); render(); });

    // ---------- Saisie ----------
    const dialog = document.getElementById('dialog');
    window.dialog = dialog;
    const field = (label, html) => `<label>${label}</label>${html}`;
    const options = obj => Object.entries(obj).map(([k, v]) => `<option value="${esc(k)}">${esc(v)}</option>`).join('');
    const list = arr => arr.map(v => `<option value="${esc(v)}">${esc(v)}</option>`).join('');

    window.openForm = function (type, childId) {
        const child = data.children.find(c => c.id === childId);
        const L = data.lists;
        const time = field('Heure', `<input type="time" name="start_time" value="${now()}" required>`);
        const notes = field('Observation (visible par les parents)', '<textarea name="notes" rows="2" maxlength="1000"></textarea>');
        const forms = {
            arrival: field('Heure d\'arrivée', `<input type="time" name="time" value="${now()}" required>`) + field('Accompagné(e) par', '<input name="dropped_off_by" maxlength="250">'),
            absence: field('Motif', '<input name="reason" maxlength="250">') + '<label><input type="checkbox" name="justified" value="1" style="width:auto"> Absence justifiée</label>',
            bottle: time + field('Quantité préparée (ml)', '<input type="number" name="quantity" min="1" max="1000" required>') + field('Quantité bue (ml)', '<input type="number" name="consumed" min="0" max="1000">') + notes,
            meal: time + field('Repas', '<input name="menu" maxlength="150">') + field('A mangé', `<select name="appreciation" required>${options(L.appreciations)}</select>`) + notes,
            snack: time + field('Goûter', '<input name="menu" maxlength="150">') + field('A mangé', `<select name="appreciation" required>${options(L.appreciations)}</select>`) + notes,
            sleep: time.replace('Heure', 'Coucher') + field('Réveil (vide = dort encore)', '<input type="time" name="end_time">') + notes,
            diaper: time + field('Type', `<select name="kind" required>${options(L.diaper_kinds)}</select>`) + notes,
            hygiene: time + field('Soin', `<select name="kind" required>${list(L.hygiene_types)}</select>`) + notes,
            activity: time + field('Catégorie', `<select name="category" required>${list(L.activity_categories)}</select>`) + field('Activité', '<input name="title" maxlength="150">') + field('Durée (min)', '<input type="number" name="duration" min="1" max="480">') + notes,
            observation: time + field('Observation (visible par les parents)', '<textarea name="notes" rows="3" maxlength="1000" required></textarea>'),
        };
        document.getElementById('dialog-title').textContent = `${LABELS[type]} — ${child.first_name}`;
        document.getElementById('fields').innerHTML = forms[type];
        const form = document.getElementById('form');
        form.onsubmit = () => {
            const values = Object.fromEntries([...new FormData(form).entries()].filter(([, v]) => v !== ''));
            queue(type, child, values);
        };
        dialog.showModal();
    };

    function queue(type, child, values) {
        const item = { uuid: uuid(), student_id: child.id, date: today() };
        if (type === 'arrival') Object.assign(item, { kind: 'arrival', time: values.time, dropped_off_by: values.dropped_off_by });
        else if (type === 'absence') Object.assign(item, { kind: 'absence', justified: values.justified === '1', reason: values.reason });
        else Object.assign(item, { kind: 'event', type, fields: values });

        const items = load(STORE.queue, []);
        items.push(item);
        save(STORE.queue, items);

        // Mise à jour locale de l'affichage en attendant la synchronisation
        if (type === 'arrival') child.status = 'present';
        if (type === 'absence') child.status = values.justified === '1' ? 'absent_justified' : 'absent';
        save(STORE.data, data);
        render();
        sync();
    }

    // ---------- Synchronisation ----------
    async function refresh() {
        try {
            const response = await fetch(DATA_URL, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
            if (response.ok && !response.redirected) {
                data = await response.json();
                save(STORE.data, data);
                render();
            }
        } catch (e) { /* hors ligne : on garde les données de l'appareil */ }
    }

    async function sync() {
        const items = load(STORE.queue, []);
        if (syncing || !navigator.onLine) return render();
        if (!items.length) return refresh();
        syncing = true;
        try {
            const response = await fetch(SYNC_URL, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                body: JSON.stringify({ device_id: deviceId, items }),
            });
            if (response.status === 419 || response.status === 401 || response.redirected) {
                addProblems(['Session expirée : reconnectez-vous puis rouvrez cette page. Vos saisies sont conservées sur l\'appareil.']);
                return;
            }
            if (!response.ok) return;
            const { results } = await response.json();
            const done = new Set();
            const problems = [];
            results.forEach(r => {
                done.add(r.uuid);
                if (r.status === 'conflict' || r.status === 'invalid') {
                    const item = items.find(i => i.uuid === r.uuid);
                    const child = data?.children.find(c => c.id === item?.student_id);
                    problems.push(`${child ? child.first_name : 'Enfant'} — ${LABELS[item?.type || item?.kind] || ''} : ${r.message}`);
                }
            });
            save(STORE.queue, load(STORE.queue, []).filter(i => !done.has(i.uuid)));
            addProblems(problems);
            localStorage.setItem(STORE.last, now());
            await refresh();
        } catch (e) {
            /* réseau coupé pendant l'envoi : la file reste intacte, nouvel essai plus tard */
        } finally {
            syncing = false;
            render();
        }
    }

    function addProblems(messages) {
        if (messages.length) save(STORE.problems, [...load(STORE.problems, []), ...messages]);
    }
    window.clearProblems = () => { save(STORE.problems, []); render(); };

    document.getElementById('sync').addEventListener('click', sync);
    window.addEventListener('online', sync);
    window.addEventListener('offline', render);
    setInterval(sync, 60000);

    if ('serviceWorker' in navigator) {
        // Script servi sous /app/creche/ : sa portée par défaut couvre la page hors ligne.
        navigator.serviceWorker.register(@json(route('app.creche.offline.sw', [], false))).catch(() => {});
    }

    render();
    sync();
})();
</script>
</body>
</html>
