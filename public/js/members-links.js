/*
 * Download-Links (Erweiterung members) in der Verwaltung:
 *  - Mediathek (window.CMSMedia.extend): Kontextmenü „Download-Link erstellen …“ / „Zu Download-Link hinzufügen …“, Abschnitt bei
 *    Mehrfachauswahl, Abschnitt „Download-Links“ je Datei (aktive Links, aus ext.members.links), Markierung in der Vorschau,
 *    Link „Download-Links“ in der Seitenleiste. Dialog: neuer Link (Titel, Empfänger, Gültigkeit, Nachricht, E-Mail) oder Dateien
 *    zu einem aktiven Link hinzufügen; danach Link zum Kopieren.
 *  - Seite /admin/download-links/…: Dateien über die Mediathek hinzufügen (CMSMedia.pickMany), entfernen, Link kopieren.
 * Angaben und Texte (schon übersetzt) aus CMSAdmin.extData('members').links – keine Inline-Skripte (CSP).
 */
(() => {
  const d = document;
  const cfg = () => window.CMSAdmin?.extData?.('members')?.links || null;
  const L = k => cfg()?.text?.[k] ?? k;
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fill = (s, v) => String(s).replace(/\{(\w+)\}/g, (_, k) => v[k] ?? '');
  const csrf = () => d.getElementById('adm-csrf')?.value || '';

  async function call(url, body) {
    const r = await fetch(url, { method: body ? 'POST' : 'GET', credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-CSRF-Token': csrf(), ...(body ? { 'Content-Type': 'application/json' } : {}) }, body: body ? JSON.stringify(body) : undefined });
    const data = await r.json().catch(() => ({}));
    if (!r.ok || data.ok === false) throw new Error(data.error || 'Fehler ' + r.status);
    return data;
  }

  async function copy(text, btn) {
    try { await navigator.clipboard.writeText(text); } catch {
      const i = d.createElement('textarea'); i.value = text; d.body.append(i); i.select(); d.execCommand('copy'); i.remove();
    }
    if (btn) { const o = btn.innerHTML; btn.textContent = L('Kopiert'); setTimeout(() => { btn.innerHTML = o; }, 1600); }
  }

  // ------------------------------------------------------------ Mediathek

  const refOf = (f, id) => (f.pool ? 'p:' + f.pool + ':' : 'm:') + id;

  /** Dialog: neuer Link bzw. zu bestehendem hinzufügen. items = [{id, display}] */
  async function dialog(f, items) {
    const c = cfg();
    if (!c) return;
    const ui = window.CMSMedia.ui;
    const refs = items.map(m => refOf(f, m.id));
    let meta = { links: [], defaults: {} };
    try { meta = await call(c.api); } catch (ex) { ui.toast(ex.message); return; }
    const dlg = ui.inBox('mbl-dlg', '<dialog id="mbl-dlg" class="adm-dialog mbl-dlg" aria-labelledby="mbl-dlg-h"></dialog>');
    const title = items.length === 1 ? (items[0].display || '') : '';
    const has = meta.links.length > 0;
    dlg.innerHTML = `<form method="dialog" class="mbl-dlg__form" novalidate>
      <h2 id="mbl-dlg-h">${esc(L('Download-Link erstellen'))}</h2>
      <p class="adm-muted">${esc(items.length === 1 ? fill(L('Datei: {name}'), { name: items[0].display || '' }) : fill(L('{n} Dateien ausgewählt'), { n: items.length }))}</p>
      ${has ? `<fieldset class="mbl-dlg__mode"><legend class="adm-sr">${esc(L('Art'))}</legend>
        <label class="f-check"><input type="radio" name="mode" value="new" checked> <span>${esc(L('Neuer Link'))}</span></label>
        <label class="f-check"><input type="radio" name="mode" value="add"> <span>${esc(L('Zu bestehendem Link hinzufügen'))}</span></label></fieldset>` : ''}
      <div data-new>
        <div class="f"><label for="mbl-d-title">${esc(L('Titel'))} <span aria-hidden="true">*</span></label><input id="mbl-d-title" name="title" maxlength="191" required value="${esc(title)}" placeholder="${esc(L('z. B. Pressefotos Sommerfest'))}"></div>
        <div class="mbl-dlg__two">
          <div class="f"><label for="mbl-d-rn">${esc(L('Empfänger (Name)'))}</label><input id="mbl-d-rn" name="recipient_name" maxlength="120"></div>
          <div class="f"><label for="mbl-d-re">${esc(L('E-Mail-Adresse'))}</label><input id="mbl-d-re" name="recipient_email" type="email" maxlength="191"></div>
        </div>
        <div class="f"><label for="mbl-d-exp">${esc(L('Gültig bis'))}</label><input id="mbl-d-exp" name="expires" type="date" required value="${esc(meta.defaults.expires || '')}" min="${new Date().toISOString().slice(0, 10)}" max="${esc(meta.defaults.max || '')}"></div>
        <div class="f"><label for="mbl-d-msg">${esc(L('Nachricht'))}</label><textarea id="mbl-d-msg" name="message" rows="3" maxlength="4000"></textarea></div>
        <label class="f-check"><input type="checkbox" name="send" value="1" checked> <span>${esc(L('Link gleich per E-Mail senden (wenn eine Adresse eingetragen ist)'))}</span></label>
      </div>
      ${has ? `<div data-add hidden><div class="f"><label for="mbl-d-link">${esc(L('Download-Link'))}</label><select id="mbl-d-link" name="link">
        ${meta.links.map(l => `<option value="${l.id}">${esc(l.title)} – ${esc(fill(L('{n} Dateien'), { n: l.items }))}</option>`).join('')}</select></div></div>` : ''}
      <p class="f-error" data-err role="alert" hidden></p>
      <div class="adm-row mbl-dlg__foot"><button type="button" class="adm-btn adm-btn--ghost" data-x>${esc(L('Abbrechen'))}</button><button class="adm-btn adm-btn--primary" data-go>${esc(L('Link erstellen'))}</button></div>
    </form>`;
    const form = dlg.querySelector('form'), err = dlg.querySelector('[data-err]'), go = dlg.querySelector('[data-go]');
    const mode = () => form.mode?.value || 'new';
    form.addEventListener('change', e => {
      if (e.target.name !== 'mode') return;
      dlg.querySelector('[data-new]').hidden = mode() !== 'new';
      const a = dlg.querySelector('[data-add]'); if (a) a.hidden = mode() !== 'add';
      go.textContent = mode() === 'new' ? L('Link erstellen') : L('Hinzufügen');
    });
    dlg.querySelector('[data-x]').onclick = () => dlg.close();
    form.addEventListener('submit', async e => {
      e.preventDefault();
      err.hidden = true;
      go.disabled = true;
      try {
        let r;
        if (mode() === 'add') {
          r = await call(fill(c.add, { id: form.link.value }), { refs });
          ui.toast(r.added ? fill(L('{n} Dateien hinzugefügt'), { n: r.added }) : L('Schon enthalten'));
        } else {
          if (!form.title.value.trim()) { form.title.focus(); throw new Error(L('Bitte einen Titel angeben.')); }
          r = await call(c.api, { refs, title: form.title.value, recipient_name: form.recipient_name.value, recipient_email: form.recipient_email.value,
            expires: form.expires.value, message: form.message.value, send: form.send.checked });
        }
        done(dlg, r.link, r.mail, f);
      } catch (ex) { err.textContent = ex.message; err.hidden = false; }
      go.disabled = false;
    });
    dlg.showModal();
    (has ? form.querySelector('[name=mode]') : form.title).focus();
    if (!title && !has) form.title.focus();
  }

  function done(dlg, link, mail, f) {
    dlg.innerHTML = `<div class="mbl-dlg__form">
      <h2 id="mbl-dlg-h">${esc(L('Download-Link bereit'))}</h2>
      <p><strong>${esc(link.title)}</strong> · ${esc(fill(L('gültig bis {date}'), { date: link.expires_label || link.expires }))}</p>
      <div class="mbl-url"><input id="mbl-d-url" type="text" readonly value="${esc(link.url)}" aria-label="${esc(L('Link'))}"><button type="button" class="adm-btn adm-btn--small adm-btn--primary" data-copy>${esc(L('Kopieren'))}</button></div>
      ${mail ? `<p class="adm-muted" role="status">${esc(mail)}</p>` : ''}
      <div class="adm-row mbl-dlg__foot"><a class="adm-btn adm-btn--ghost" href="${esc(link.edit)}">${esc(L('Einstellungen und Abrufe'))}</a><button type="button" class="adm-btn" data-x>${esc(L('Fertig'))}</button></div>
    </div>`;
    const inp = dlg.querySelector('#mbl-d-url');
    dlg.querySelector('[data-copy]').onclick = e => copy(link.url, e.currentTarget);
    dlg.querySelector('[data-x]').onclick = () => dlg.close();
    inp.focus(); inp.select();
    f?.load?.([...(f.sel || [])][0]);   // Markierungen neu laden
  }

  const plugin = {
    name: 'members-links',
    menu(f, ids, one) {
      if (!cfg() || f.mode !== 'library' || !ids.length) return [];
      const items = ids.map(id => (f.items || []).find(m => m.id === id) || (one && one.id === id ? one : { id }));
      return [[ids.length > 1 ? fill(L('Download-Link für {n} Dateien …'), { n: ids.length }) : L('Download-Link erstellen …'), () => dialog(f, items), false, 'share', 'link']];
    },
    multi(f, items, el) {
      if (!cfg()) return;
      const sec = d.createElement('section');
      sec.className = 'fx-i-sec mbl-sec';
      sec.innerHTML = `<h3>${esc(L('Download-Link'))}</h3><p class="fx-i-hint">${esc(L('Die ausgewählten Dateien per Link an Personen ohne Konto weitergeben.'))}</p>
        <button type="button" class="adm-btn adm-btn--small">${esc(fill(L('Download-Link für {n} Dateien …'), { n: items.length }))}</button>`;
      sec.querySelector('button').onclick = () => dialog(f, items);
      el.append(sec);
    },
    panel(f, m) {
      if (!cfg()) return;
      const links = m.ext?.members?.links || [];
      const sec = d.createElement('section');
      sec.className = 'fx-i-sec mbl-sec';
      sec.innerHTML = `<h3>${esc(L('Download-Links'))}</h3>
        ${links.length ? `<ul class="mbl-sec__list">${links.map(l => `<li><a href="${esc(fill(cfg().edit, { id: l.id }))}">${esc(l.title)}</a></li>`).join('')}</ul>`
          : `<p class="fx-i-hint">${esc(L('In keinem aktiven Download-Link.'))}</p>`}
        <button type="button" class="adm-btn adm-btn--small">${esc(L('Download-Link erstellen …'))}</button>`;
      sec.querySelector('button').onclick = () => dialog(f, [m]);
      const anchor = f.$info.querySelector('.fx-editbtn');
      anchor ? anchor.before(sec) : f.$info.append(sec);
    },
    badge(m) {
      return m.ext?.members?.links?.length ? `<span class="mbl-badge" title="${esc(L('In einem aktiven Download-Link'))}" aria-label="${esc(L('In einem aktiven Download-Link'))}"></span>` : '';
    },
    side() {
      const c = cfg();
      return c ? [{ label: L('Download-Links'), href: c.home, icon: 'link', title: L('Alle Download-Links') }] : [];
    },
  };

  const register = () => { if (window.CMSMedia?.extend) { window.CMSMedia.extend(plugin); return true; } return false; };
  if (!register()) d.addEventListener('DOMContentLoaded', register, { once: true });

  // ------------------------------------------------------------ Seite „Download-Link“

  function editPage() {
    const list = d.querySelector('[data-mbl-files]');
    if (!list) return;
    const count = d.querySelector('[data-mbl-count]'), empty = d.querySelector('[data-mbl-empty]');
    const sync = () => { const n = list.children.length; if (count) count.textContent = n; if (empty) empty.hidden = n > 0; };
    const have = () => new Set([...list.querySelectorAll('input[name="refs[]"]')].map(i => i.value));
    list.addEventListener('click', e => {
      const b = e.target.closest('[data-mbl-remove]');
      if (b) { b.closest('li').remove(); sync(); }
    });
    d.querySelector('[data-mbl-pick]')?.addEventListener('click', async () => {
      if (!window.CMSMedia?.pickMany) return;
      const picked = await window.CMSMedia.pickMany('file', []);
      if (!picked) return;
      const h = have();
      for (const m of picked) {
        const ref = 'm:' + m.id;
        if (h.has(ref)) continue;
        const li = d.createElement('li');
        li.className = 'mbl-file';
        const ext = String(m.filename || m.name || '').split('.').pop().toUpperCase();
        li.innerHTML = `<input type="hidden" name="refs[]" value="${esc(ref)}">
          <span class="mbl-file__thumb" aria-hidden="true">${m.kind === 'image' && m.thumb ? `<img src="${esc(m.thumb)}" alt="">` : esc(ext || '–')}</span>
          <span class="mbl-file__info"><strong>${esc(m.display || m.name || ('#' + m.id))}</strong><span class="adm-muted">${esc(m.filename || m.name || '')}${m.size ? ' · ' + esc(m.size) : ''}</span></span>
          <button type="button" class="adm-btn adm-btn--small adm-btn--ghost" data-mbl-remove>×<span class="adm-sr">${esc(fill(L('Entfernen: {name}'), { name: m.display || '' }))}</span></button>`;
        list.append(li);
      }
      sync();
    });
    d.querySelectorAll('[data-mbl-copy]').forEach(b => b.addEventListener('click', () => {
      const i = d.getElementById(b.dataset.mblCopy);
      if (i) copy(i.value, b);
    }));
  }
  d.readyState === 'loading' ? d.addEventListener('DOMContentLoaded', editPage, { once: true }) : editPage();
})();
