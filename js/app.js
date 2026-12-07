/* global OC */
(function () {
    'use strict';
    const root = document.getElementById('agt-app');
    const url = path => OC.generateUrl('/apps/agtkalender' + path);
    const esc = value => String(value == null ? '' : value).replace(/[&<>"']/g, ch => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[ch]));
    let state = null, stats = null, tab = 'calendar', selectedWeek = null, weekOrder = 'asc', busy = false, notice = null;
    let groupOptions = [], groupSearch = '', groupStatus = 'loading', groupSearchTimer = null, groupRequest = 0;

    async function api(path, method = 'GET', data) {
        const options = {method, credentials: 'same-origin', headers: {requesttoken: OC.requestToken, Accept: 'application/json'}};
        if (data) { options.headers['Content-Type'] = 'application/x-www-form-urlencoded;charset=UTF-8'; options.body = new URLSearchParams(data); }
        const response = await fetch(url(path), options);
        let body;
        try { body = await response.json(); } catch (_) { body = {}; }
        if (!response.ok) { throw new Error(body.error || 'Die Anfrage ist fehlgeschlagen.'); }
        return body;
    }

    async function load() {
        state = await api('/api/overview');
        if (!state.canBook) { tab = 'calendar'; selectedWeek = null; }
        if (state.admin && tab === 'stats') { stats = await api('/api/statistics'); }
        render();
        if (state.admin && tab === 'admin') { loadGroups(groupSearch); }
    }

    function groupSelectOptions() {
        const prompt = groupStatus === 'loading' ? 'Gruppen werden geladen…' : groupStatus === 'error' ? 'Gruppen konnten nicht geladen werden' : groupOptions.length ? 'Bitte Gruppe auswählen' : 'Keine Gruppe gefunden';
        return `<option value="">${prompt}</option>${groupOptions.map(group => `<option value="${esc(group.id)}">${esc(group.name)} (${esc(group.id)})</option>`).join('')}`;
    }

    async function loadGroups(query) {
        const request = ++groupRequest;
        groupStatus = 'loading';
        const select = root.querySelector('#agt-department select[name="groupId"]');
        if (select) { select.innerHTML = groupSelectOptions(); }
        try {
            const groups = await api('/api/groups?query=' + encodeURIComponent(query));
            if (request !== groupRequest || tab !== 'admin') { return; }
            groupOptions = groups;
            groupStatus = 'ready';
            const current = root.querySelector('#agt-department select[name="groupId"]');
            if (current) { current.innerHTML = groupSelectOptions(); }
        } catch (err) {
            if (request !== groupRequest || tab !== 'admin') { return; }
            groupOptions = [];
            groupStatus = 'error';
            setNotice('Nextcloud-Gruppen konnten nicht geladen werden: ' + err.message, true);
        }
    }

    function refreshAtWeekChange() {
        if (!state || busy || !state.weeks.length) { return; }
        const nextMonday = new Date(weekMonday(state.weeks[0].key).getTime() + 7 * 86400000);
        // Compare dates in Berlin: the server uses the same timezone for ISO weeks.
        if (localInput(new Date()).slice(0, 10) >= nextMonday.toISOString().slice(0, 10)) {
            load().catch(err => setNotice(err.message, true));
        }
    }

    function setNotice(message, error = false) { notice = {message, error}; render(); }
    function date(ts) { return new Intl.DateTimeFormat('de-DE', {dateStyle: 'medium', timeStyle: 'short', timeZone: 'Europe/Berlin'}).format(new Date(ts * 1000)); }
    function localInput(dateObj) {
        const parts = new Intl.DateTimeFormat('sv-SE', {year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: 'Europe/Berlin'}).formatToParts(dateObj);
        const p = Object.fromEntries(parts.map(item => [item.type, item.value]));
        return `${p.year}-${p.month}-${p.day}T${p.hour}:${p.minute}`;
    }

    function weekMonday(key) {
        const match = /^(\d{4})-W(\d{2})$/.exec(key);
        if (!match) { return null; }
        const year = Number(match[1]), week = Number(match[2]);
        const jan4 = new Date(Date.UTC(year, 0, 4));
        const weekday = jan4.getUTCDay() || 7;
        return new Date(Date.UTC(year, 0, 4 + (week - 1) * 7 - (weekday - 1)));
    }

    function weekLabel(key) {
        const monday = weekMonday(key);
        if (!monday) { return key; }
        const match = /^(\d{4})-W(\d{2})$/.exec(key);
        const sunday = new Date(monday.getTime() + 6 * 86400000);
        const format = d => new Intl.DateTimeFormat('de-DE', {day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'UTC'}).format(d);
        return `KW${match[2]}: ${format(monday)} – ${format(sunday)}`;
    }

    function typeLabel(type) {
        return {exchange: 'Gerätetausch', training: 'Ausbildungsgeräte', other: 'Sonstiges'}[type] || 'Unbekannt';
    }

    function weekCard(w) {
        const free = Math.max(0, w.capacity - w.reserved);
        const percent = w.capacity ? Math.min(100, w.reserved / w.capacity * 100) : 0;
        const selectable = state.canBook && !w.blocked && free > 0;
        const content = `<div class="agt-week-title"><strong>${esc(weekLabel(w.key))}</strong>${w.blocked ? '<span class="agt-status">Gesperrt</span>' : ''}</div>
            <div class="agt-week-count"><strong>${free}</strong> frei von ${w.capacity} Geräten</div>
            <div class="agt-progress" role="img" aria-label="${Math.round(percent)} Prozent Auslastung"><span style="width:${percent}%"></span></div>
            <div class="agt-muted">${w.reserved} Geräte gebucht</div>
            ${selectable ? '<span class="agt-select-hint">Geräte für diese KW buchen →</span>' : ''}`;
        return `<article class="agt-week ${w.blocked ? 'blocked' : ''} ${selectedWeek === w.key ? 'selected' : ''}">
          ${state.canBook ? `<button class="agt-week-select" type="button" data-week="${esc(w.key)}" ${selectable ? '' : 'disabled'} aria-label="${esc(weekLabel(w.key))}: ${selectable ? 'Buchung öffnen' : 'nicht buchbar'}">${content}</button>` : `<div class="agt-week-select agt-week-readonly">${content}</div>`}
          ${state.admin ? `<form class="agt-week-form"><input type="hidden" name="key" value="${esc(w.key)}">
            <label class="agt-field">Kapazität dieser KW<input name="capacity" type="number" min="0" max="10000" value="${w.capacity}" required></label>
            <label class="agt-field agt-check"><input name="blocked" type="checkbox" ${w.blocked ? 'checked' : ''}> Neue Buchungen sperren</label>
            <button class="agt-btn agt-btn-primary" type="submit">KW speichern</button>
          </form>` : ''}
        </article>`;
    }

    function calendar() {
        return `<section class="agt-card agt-calendar"><div class="agt-section-head"><div><h2>Kalenderwochen und Verfügbarkeit</h2><p class="agt-muted">${state.canBook ? 'Wähle eine freie KW, um das Buchungsformular zu öffnen.' : 'Hier siehst du die verfügbare Gerätezahl pro Kalenderwoche.'} Eine Buchung zählt in jeder KW zwischen Abholung und Rückgabe.</p></div>${state.admin ? '<span class="agt-hint">Kapazität und Sperre direkt pro Woche ändern</span>' : ''}</div>${!state.canBook ? '<p class="agt-readonly-notice">Diese Ansicht ist für dich schreibgeschützt. Buchungen können AGT-Verantwortliche vornehmen.</p>' : ''}<div class="agt-week-grid">${state.weeks.map(weekCard).join('')}</div></section>`;
    }

    function bookingForm() {
        if (!state.canBook) { return calendar(); }
        const week = state.weeks.find(w => w.key === selectedWeek);
        if (!week || week.blocked || week.capacity <= week.reserved) { selectedWeek = null; return calendar(); }
        if (!state.departments.length) { return '<div class="agt-card">Es ist noch keine Feuerwehrgruppe für dich eingerichtet.</div>'; }
        const monday = weekMonday(week.key);
        const day = monday.toISOString().slice(0, 10);
        const pickup = `${day}T09:00`, returnAt = `${day}T12:00`;
        const past = new Date(pickup).getTime() < Date.now();
        return `<div class="agt-book-layout"><form id="agt-book" class="agt-card"><div class="agt-form-head"><div><h2>Geräte buchen</h2><p class="agt-muted">${esc(weekLabel(week.key))}</p></div><button type="button" class="agt-btn" data-action="chooseWeek">Andere KW wählen</button></div>
          ${past ? '<p class="agt-message error agt-past-warning">Der vorausgefüllte Montag liegt bereits in der Vergangenheit. Bitte wähle einen zukünftigen Abholtermin.</p>' : ''}
          <label class="agt-field">Feuerwehr<select name="departmentId" required>${state.departments.map(d => `<option value="${d.id}">${esc(d.name)}</option>`).join('')}</select></label>
          <label class="agt-field">Anzahl der Geräte<input name="quantity" type="number" min="1" max="10000" value="1" required></label>
          <label class="agt-field">Abholung (Datum und Uhrzeit)<input name="pickupAt" type="datetime-local" value="${pickup}" required></label>
          <label class="agt-field">Rückgabe (Datum und Uhrzeit)<input name="returnAt" type="datetime-local" value="${returnAt}" required></label>
          <label class="agt-field">Buchungsart<select name="type" required><option value="exchange">Eigene Geräte nutzen, später Tauschgeräte nehmen</option><option value="training">Zusätzliche Geräte für Ausbildung abholen und zurückbringen</option><option value="other">Sonstiges</option></select></label>
          <label class="agt-field">Ansprechpartner<input name="contact" maxlength="150" required></label>
          <label class="agt-field">Telefonnummer<input name="phone" type="tel" maxlength="60" required></label>
          <label class="agt-field">Bemerkung (optional)<textarea name="remarks" maxlength="2000"></textarea></label>
          <button class="agt-btn agt-btn-primary" type="submit">Verbindlich buchen</button></form>
          ${calendar()}</div>`;
    }

    function bookings() {
        return `<div class="agt-card"><h2>${state.admin ? 'Alle Buchungen' : 'Meine Buchungen'}</h2><div class="agt-list">${state.bookings.length ? state.bookings.map(b => `<div class="agt-card agt-booking ${b.status === 'cancelled' ? 'cancelled' : ''}">
          <div class="agt-booking-head"><div><strong>#${b.id} · ${esc(b.department)}</strong><div class="agt-muted">${b.quantity} Gerät${b.quantity === 1 ? '' : 'e'} · ${esc(typeLabel(b.type))}</div></div><span>${b.status === 'active' ? 'Aktiv' : 'Storniert'}</span></div>
          <p><strong>Abholung:</strong> ${date(b.pickupAt)} Uhr<br><strong>Rückgabe:</strong> ${date(b.returnAt)} Uhr</p>
          <p><strong>Kontakt:</strong> ${esc(b.contact)} · ${esc(b.phone)}<br><strong>KW:</strong> ${b.weeks.map(esc).join(', ')}</p>
          ${b.remarks ? `<p><strong>Bemerkung:</strong> ${esc(b.remarks)}</p>` : ''}
          ${b.status === 'cancelled' && b.cancelReason ? `<p class="agt-cancel-reason"><strong>Stornogrund:</strong> ${esc(b.cancelReason)}</p>` : ''}
          ${state.admin ? `<p class="agt-muted">Gebucht von ${esc(b.userId)} · E-Mail: ${b.mailStatus === 'sent' ? 'versandt' : b.mailStatus === 'failed' ? 'fehlgeschlagen' : 'ausstehend'}</p>` : ''}
          ${state.admin && b.status === 'cancelled' && b.cancelReason ? `<p class="agt-muted">Storniert von ${esc(b.cancelledBy)} · Storno-Mail: ${b.cancelMailStatus === 'sent' ? 'versandt' : b.cancelMailStatus === 'failed' ? 'fehlgeschlagen' : 'ausstehend'}</p>` : ''}
          ${b.status === 'active' ? `<div class="agt-booking-actions"><details class="agt-quantity-details"><summary class="agt-btn">Menge ändern</summary>
            <form class="agt-quantity-form" data-id="${b.id}"><label class="agt-field">Neue Gerätezahl<input name="quantity" type="number" min="1" max="10000" value="${b.quantity}" required></label>
            <p class="agt-muted">Aktuell ${b.quantity} Geräte. Die Änderung gilt für alle betroffenen Kalenderwochen.</p>
            <button class="agt-btn agt-btn-primary" type="submit">Menge speichern</button></form></details>
            <details class="agt-cancel-details"><summary class="agt-btn agt-btn-danger">Stornieren</summary>
            <form class="agt-cancel-form" data-id="${b.id}"><label class="agt-field">Stornogrund<textarea name="reason" maxlength="2000" required placeholder="Warum wird diese Buchung storniert?"></textarea></label>
            <button class="agt-btn agt-btn-danger" type="submit">Stornierung bestätigen</button></form></details></div>
            ${state.admin && b.mailStatus !== 'sent' ? `<button class="agt-btn" data-action="resend" data-id="${b.id}">Buchungsbestätigung erneut senden</button>` : ''}` :
            state.admin && b.cancelReason && b.cancelMailStatus !== 'sent' ? `<button class="agt-btn" data-action="resendCancellation" data-id="${b.id}">Storno-Mail erneut senden</button>` : ''}
          </div>`).join('') : '<p>Noch keine Buchungen vorhanden.</p>'}</div></div>`;
    }

    function admin() {
        const s = state.settings;
        return `<div class="agt-grid"><form id="agt-settings" class="agt-card"><h2>Grundeinstellungen</h2>
          <label class="agt-field">Geräte pro KW (Standard)<input type="number" name="defaultCapacity" min="1" max="10000" value="${s.defaultCapacity}" required></label>
          <label class="agt-field">Angezeigte Kalenderwochen<input type="number" name="visibleWeeks" min="1" max="104" value="${s.visibleWeeks}" required></label>
          <label class="agt-field">E-Mail für Buchungsbestätigungen<input type="email" name="notificationEmail" value="${esc(s.notificationEmail)}" required></label>
          <label class="agt-field">Nextcloud-Gruppe für App-Admins<input name="adminGroup" value="${esc(s.adminGroup)}" required></label>
          <p class="agt-muted">Die Anzeige beginnt immer mit der aktuellen KW und erweitert sich nach jeder abgelaufenen Woche automatisch. Die Standardkapazität gilt für neue Wochen; bereits angelegte Wochen bearbeitest du einzeln.</p><button class="agt-btn agt-btn-primary">Speichern</button></form>
          <form id="agt-department" class="agt-card"><h2>Feuerwehr zuordnen</h2>
          <label class="agt-field">Name der Feuerwehr<input name="name" maxlength="150" required></label>
          <label class="agt-field">Nextcloud-Gruppe suchen<input name="groupSearch" type="search" maxlength="100" placeholder="Name oder Gruppen-ID" value="${esc(groupSearch)}" autocomplete="off"></label>
          <label class="agt-field">Nextcloud-Gruppe auswählen<select name="groupId" required>${groupSelectOptions()}</select></label>
          <p class="agt-muted">Angezeigt werden bis zu 50 Gruppen. Bei Bedarf nach Name oder ID suchen.</p>
          <button class="agt-btn agt-btn-primary">Feuerwehr hinzufügen</button><hr><h3>Zuordnungen</h3>
          ${state.departments.map(d => `<p>${esc(d.name)} <span class="agt-muted">(${esc(d.groupId)})</span> <button type="button" class="agt-btn" data-action="deleteDepartment" data-id="${d.id}">Entfernen</button></p>`).join('') || '<p>Noch keine Feuerwehr angelegt.</p>'}</form>
          <form id="agt-week" class="agt-card"><h2>Weitere Kalenderwoche einstellen</h2>
          <label class="agt-field">ISO-KW (z. B. 2026-W23)<input name="key" pattern="[0-9]{4}-W[0-9]{2}" value="${state.weeks[0].key}" required></label>
          <label class="agt-field">Kapazität dieser KW<input type="number" name="capacity" min="0" max="10000" value="${s.defaultCapacity}" required></label>
          <label class="agt-field agt-check"><input type="checkbox" name="blocked"> KW für neue Buchungen sperren</label>
          <button class="agt-btn agt-btn-primary">KW speichern</button><p class="agt-muted">Für die nächsten ${s.visibleWeeks} Wochen geht das direkt im Kalender. Hier kannst du auch eine spätere KW einstellen. Die Kapazität kann nicht unter die aktuelle Belegung sinken.</p></form></div>`;
    }

    function utilizationChart(weeks) {
        if (!weeks || !weeks.length) { return '<p class="agt-muted">Noch keine Kalenderwochen verfügbar.</p>'; }
        const left = 48, top = 24, height = 190, step = 43;
        const width = left + 25 + (weeks.length - 1) * step;
        const max = Math.max(5, Math.ceil(Math.max(...weeks.map(w => Math.max(Number(w.capacity), Number(w.reserved)))) / 5) * 5);
        const x = i => left + i * step;
        const y = value => top + height - Number(value) / max * height;
        const points = field => weeks.map((w, i) => `${x(i)},${y(w[field]).toFixed(2)}`).join(' ');
        const grid = Array.from({length: 5}, (_, i) => {
            const value = max * i / 4, pos = y(value);
            return `<line x1="${left}" y1="${pos}" x2="${width - 25}" y2="${pos}" class="agt-chart-grid"/><text x="${left - 9}" y="${pos + 4}" text-anchor="end" class="agt-chart-axis">${Number.isInteger(value) ? value : value.toFixed(1)}</text>`;
        }).join('');
        const labels = weeks.map((w, i) => (i % 4 === 0 || i === weeks.length - 1) ? `<text x="${x(i)}" y="${top + height + 22}" text-anchor="middle" class="agt-chart-axis">${esc(w.key.slice(5))}</text><text x="${x(i)}" y="${top + height + 37}" text-anchor="middle" class="agt-chart-axis">${esc(w.key.slice(0, 4))}</text>` : '').join('');
        const dots = weeks.map((w, i) => {
            const pct = w.capacity ? Math.round(w.reserved / w.capacity * 100) : 0;
            const title = `${weekLabel(w.key)}: ${w.reserved} von ${w.capacity} Geräten gebucht (${pct} % Auslastung)${w.blocked ? ', gesperrt' : ''}`;
            return `<circle cx="${x(i)}" cy="${y(w.reserved)}" r="4" class="agt-chart-dot"><title>${esc(title)}</title></circle>`;
        }).join('');
        return `<div class="agt-chart-scroll"><svg class="agt-chart" width="${width}" height="280" viewBox="0 0 ${width} 280" role="img" aria-label="Wöchentliche Gerätebelegung und Kapazität für die letzten acht und nächsten zwanzig Kalenderwochen">
            ${grid}<polyline points="${points('capacity')}" class="agt-chart-capacity"/><polyline points="${points('reserved')}" class="agt-chart-reserved"/>${dots}${labels}
          </svg></div><div class="agt-chart-legend"><span><i class="agt-legend-capacity"></i> Kapazität</span><span><i class="agt-legend-reserved"></i> Gebucht</span></div>`;
    }

    function statistics() {
        if (!stats) { return '<div class="agt-loading">Statistik wird geladen …</div>'; }
        const type = stats.byType || {};
        const sortedWeeks = [...stats.weeks].sort((a, b) => weekOrder === 'asc' ? a.key.localeCompare(b.key) : b.key.localeCompare(a.key));
        return `<div class="agt-grid"><div class="agt-card"><h2>Aktive Buchungen</h2><div class="agt-stat">${stats.total}</div><span class="agt-muted">${stats.cancelled} storniert</span></div>
          <div class="agt-card"><h2>Nach Buchungsart</h2><p>Gerätetausch: <strong>${type.exchange || 0}</strong></p><p>Ausbildungsgeräte: <strong>${type.training || 0}</strong></p><p>Sonstiges: <strong>${type.other || 0}</strong></p></div>
          <div class="agt-card"><h2>Je Feuerwehr</h2><div class="agt-table-wrap"><table class="agt-table"><tbody>${Object.entries(stats.byDepartment).map(([name, value]) => `<tr><td>${esc(name)}</td><td>${value}</td></tr>`).join('') || '<tr><td>Keine Buchungen</td></tr>'}</tbody></table></div></div></div>
          <div class="agt-card agt-chart-card"><h2>Auslastung pro Woche</h2><p class="agt-muted">Letzte 8 und nächste 20 Kalenderwochen. Beide Linien zeigen die Gerätezahl; Punkte zeigen Details beim Berühren oder mit der Maus.</p>${utilizationChart(stats.chartWeeks)}</div>
          <div class="agt-card agt-stat-table-card"><div class="agt-section-head"><h2>Auslastung pro KW – Tabelle</h2><label class="agt-field agt-sort-field">Nach Datum sortieren<select name="weekOrder" aria-label="Kalenderwochen nach Datum sortieren"><option value="asc" ${weekOrder === 'asc' ? 'selected' : ''}>Älteste zuerst</option><option value="desc" ${weekOrder === 'desc' ? 'selected' : ''}>Neueste zuerst</option></select></label></div><div class="agt-table-wrap"><table class="agt-table"><thead><tr><th>KW und Zeitraum</th><th>Kapazität</th><th>Gebucht</th><th>Frei</th><th>Auslastung</th><th>Status</th></tr></thead><tbody>
          ${sortedWeeks.map(w => `<tr><td>${esc(weekLabel(w.key))}</td><td>${w.capacity}</td><td>${w.reserved}</td><td>${Math.max(0,w.capacity-w.reserved)}</td><td>${w.capacity ? Math.round(w.reserved/w.capacity*100) : 0} %</td><td>${w.blocked ? 'Gesperrt' : 'Offen'}</td></tr>`).join('')}</tbody></table></div></div>`;
    }

    function render() {
        if (!state) { return; }
        const tabs = [['calendar', 'Kalender']];
        if (state.canBook) { tabs.push(['book', 'Buchen'], ['bookings', state.admin ? 'Buchungen' : 'Meine Buchungen']); }
        if (state.admin) { tabs.push(['stats', 'Statistik'], ['admin', 'Verwaltung']); }
        const content = {calendar, book: bookingForm, bookings, stats: statistics, admin};
        root.innerHTML = `<div class="agt-wrap"><header class="agt-head"><div><h1>AGT-Kalender</h1><p class="agt-subtitle">Atemschutzgeräte für Ausbildung und Tausch reservieren</p></div><span class="agt-badge">AGT</span></header>
          <nav class="agt-tabs" aria-label="AGT-Kalender">${tabs.map(([key, label]) => `<button type="button" data-tab="${key}" class="${tab === key ? 'active' : ''}" aria-current="${tab === key ? 'page' : 'false'}">${label}</button>`).join('')}</nav>
          ${notice ? `<div role="status" class="agt-message ${notice.error ? 'error' : ''}">${esc(notice.message)}</div>` : ''}${content[tab]()}</div>`;
    }

    root.addEventListener('click', async e => {
        const tabButton = e.target.closest('[data-tab]');
        if (tabButton) { tab = tabButton.dataset.tab; if (tab === 'book') { selectedWeek = null; } notice = null; if (tab === 'stats') { try { stats = await api('/api/statistics'); } catch (err) { setNotice(err.message, true); } } render(); if (tab === 'admin') { loadGroups(groupSearch); } return; }
        const weekButton = e.target.closest('[data-week]');
        if (weekButton && !weekButton.disabled && !busy) {
            const week = state.weeks.find(w => w.key === weekButton.dataset.week);
            if (state.canBook && week && !week.blocked && week.capacity > week.reserved) { selectedWeek = week.key; tab = 'book'; notice = null; render(); }
            return;
        }
        const button = e.target.closest('[data-action]');
        if (!button || busy) { return; }
        if (button.dataset.action === 'chooseWeek') { selectedWeek = null; notice = null; render(); return; }
        const id = Number(button.dataset.id), action = button.dataset.action;
        if (action === 'deleteDepartment' && !window.confirm('Feuerwehrzuordnung wirklich entfernen?')) { return; }
        busy = true; button.disabled = true;
        try {
            if (action === 'resend') { const result = await api(`/api/bookings/${id}/resend`, 'POST'); setNotice(result.mailSent ? 'Bestätigung versandt.' : 'E-Mail-Versand fehlgeschlagen. Bitte Nextcloud-Mailkonfiguration prüfen.', !result.mailSent); }
            if (action === 'resendCancellation') { const result = await api(`/api/bookings/${id}/resend-cancellation`, 'POST'); setNotice(result.mailSent ? 'Storno-Mail versandt.' : 'Storno-Mail konnte nicht an alle Empfänger gesendet werden.', !result.mailSent); }
            if (action === 'deleteDepartment') { await api(`/api/departments/${id}`, 'DELETE'); setNotice('Feuerwehrzuordnung entfernt.'); }
            await load();
        } catch (err) { setNotice(err.message, true); } finally { busy = false; }
    });

    root.addEventListener('input', e => {
        if (e.target.name !== 'groupSearch' || !state?.admin) { return; }
        groupSearch = e.target.value;
        ++groupRequest; // Ignore results from the previous search while the user is still typing.
        groupOptions = [];
        groupStatus = 'loading';
        const select = e.target.form.elements.groupId;
        select.innerHTML = groupSelectOptions();
        window.clearTimeout(groupSearchTimer);
        groupSearchTimer = window.setTimeout(() => loadGroups(groupSearch.trim()), 250);
    });

    root.addEventListener('change', e => {
        if (e.target.name === 'weekOrder') { weekOrder = e.target.value === 'desc' ? 'desc' : 'asc'; render(); return; }
        if (e.target.name === 'pickupAt') {
            const form = e.target.form, pickup = new Date(e.target.value);
            if (!isNaN(pickup.getTime())) { form.elements.returnAt.value = localInput(new Date(pickup.getTime() + 3 * 3600000)); }
            if (pickup.getTime() >= Date.now()) { form.querySelector('.agt-past-warning')?.remove(); }
        }
        if (e.target.name === 'key' && state && state.admin) {
            const week = state.weeks.find(w => w.key === e.target.value);
            if (week) { e.target.form.elements.capacity.value = week.capacity; e.target.form.elements.blocked.checked = week.blocked; }
        }
    });

    root.addEventListener('submit', async e => {
        if (!e.target.matches('#agt-book, #agt-settings, #agt-department, #agt-week, .agt-week-form, .agt-cancel-form, .agt-quantity-form')) { return; }
        e.preventDefault(); if (busy) { return; }
        busy = true;
        const form = e.target, button = form.querySelector('button[type=submit], button:not([type])');
        button.disabled = true;
        const data = Object.fromEntries(new FormData(form));
        let path, message;
        if (form.id === 'agt-book') { path = '/api/book'; message = 'Buchung gespeichert und Bestätigung versandt.'; }
        if (form.classList.contains('agt-quantity-form')) { path = `/api/bookings/${Number(form.dataset.id)}/quantity`; message = 'Gerätezahl geändert. Beide Parteien wurden per E-Mail informiert.'; }
        if (form.classList.contains('agt-cancel-form')) { path = `/api/bookings/${Number(form.dataset.id)}/cancel`; message = 'Buchung storniert. Beide Parteien wurden per E-Mail informiert.'; }
        if (form.id === 'agt-settings') { path = '/api/settings'; message = 'Einstellungen gespeichert.'; }
        if (form.id === 'agt-department') { path = '/api/departments'; message = 'Feuerwehr hinzugefügt.'; }
        if (form.id === 'agt-week' || form.classList.contains('agt-week-form')) { path = '/api/weeks'; data.blocked = form.elements.blocked.checked ? 'true' : 'false'; message = `${weekLabel(data.key)} gespeichert.`; }
        try {
            const result = await api(path, 'POST', data);
            if (form.id === 'agt-book') { tab = 'bookings'; selectedWeek = null; if (!result.mailSent) { message = 'Buchung gespeichert, aber E-Mail-Versand fehlgeschlagen. Bitte Admin informieren.'; } }
            if (form.classList.contains('agt-quantity-form')) { message = `Gerätezahl von ${result.oldQuantity} auf ${result.newQuantity} geändert. ${result.mailSent ? 'Beide Parteien wurden per E-Mail informiert.' : 'Die Änderungs-Mail konnte nicht an alle Empfänger gesendet werden. Bitte Admin informieren.'}`; }
            if (form.classList.contains('agt-cancel-form') && !result.mailSent) { message = 'Buchung storniert, aber die Storno-Mail konnte nicht an alle Empfänger gesendet werden. Bitte Admin informieren.'; }
            notice = {message, error: (form.id === 'agt-book' || form.classList.contains('agt-cancel-form') || form.classList.contains('agt-quantity-form')) && !result.mailSent};
            await load();
        } catch (err) { setNotice(err.message, true); } finally { busy = false; button.disabled = false; }
    });

    document.addEventListener('visibilitychange', () => { if (!document.hidden) { refreshAtWeekChange(); } });
    window.setInterval(refreshAtWeekChange, 60000);
    load().catch(err => { root.innerHTML = `<div class="agt-message error">${esc(err.message)}</div>`; });
})();
