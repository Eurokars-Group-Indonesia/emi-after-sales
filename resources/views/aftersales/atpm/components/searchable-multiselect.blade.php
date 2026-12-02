{{--
    Multi select yang bisa dicari (tanpa library tambahan), untuk filter di toolbar.
    Pakai: <select multiple data-afsel-multi data-placeholder="Semua dealer" data-unit="dealer"> lalu @include file ini sekali.
    Opsi <option>: data-label (teks utama), data-code (teks kecil di kanan, ikut dicari).
    <select> asli tetap menyimpan nilai (disembunyikan) → $(select).val() mengembalikan array pilihan.
    API: afselMultiSelect(selectEl) → { sync(), values(), setValues(array), focus() }
--}}
<style>
    .afsel-ms { position: relative; }
    .afsel-ms .afsel-ms-toggle.form-select { display: flex; align-items: center; gap: 6px; width: 100%; max-width: none; text-align: left; padding-right: 2.25rem; cursor: pointer; }
    .afsel-ms.has-value .afsel-ms-toggle.form-select { padding-right: 3.4rem; }   /* ruang untuk tombol × + panah */
    .afsel-ms-toggle .afsel-ms-text { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .afsel-ms-toggle .afsel-ms-text.is-placeholder { color: var(--mz-muted, #6b747d); }
    .afsel-ms-badge { flex: none; font-size: 11px; font-weight: 700; padding: 0 7px; border-radius: 999px; background: var(--mz-ink, #1b2027); color: #fff; }
    .afsel-ms-clear { position: absolute; right: 26px; top: 50%; transform: translateY(-50%); border: 0; background: none; padding: 0 4px; color: var(--mz-muted, #6b747d); line-height: 1; }
    .afsel-ms-clear:hover { color: var(--mz-red, #a6192e); }
    .afsel-ms-panel {
        position: absolute; left: 0; top: calc(100% + 4px); min-width: 300px; width: max-content; max-width: min(420px, 92vw); z-index: 1060;
        background: #fff; border: 1px solid var(--mz-line, #e2e5e9); border-radius: 8px; box-shadow: 0 6px 16px rgba(16, 24, 40, .12); padding: 6px;
    }
    .afsel-ms-search { position: relative; }
    .afsel-ms-search .bi-search { position: absolute; left: 10px; top: 50%; transform: translateY(-50%); font-size: 12px; color: var(--mz-muted, #6b747d); pointer-events: none; }
    .afsel-ms-search .form-control { padding-left: 30px; }
    .afsel-ms-actions { display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 6px 4px 4px; font-size: 12px; }
    .afsel-ms-actions button { border: 0; background: none; padding: 0; color: var(--mz-red, #a6192e); font-weight: 600; font-size: 12px; }
    .afsel-ms-actions button:disabled { color: var(--mz-silver, #c3c8ce); }
    .afsel-ms-list { list-style: none; margin: 0; padding: 0; max-height: 260px; overflow-y: auto; }
    .afsel-ms-item { display: flex; align-items: center; gap: 8px; padding: 5px 8px; border-radius: 6px; font-size: 13px; cursor: pointer; color: var(--mz-ink, #1b2027); }
    .afsel-ms-item input { flex: none; margin: 0; pointer-events: none; accent-color: var(--mz-red, #a6192e); }
    .afsel-ms-item span { flex: 1; min-width: 0; }
    .afsel-ms-item small { color: var(--mz-muted, #6b747d); font-size: 11px; white-space: nowrap; }
    .afsel-ms-item.is-active { background: var(--mz-bg-soft, #f6f7f9); }
    .afsel-ms-item.is-selected span { font-weight: 600; }
    .afsel-ms-item mark { padding: 0; background: var(--mz-red-tint, #fff1f3); color: var(--mz-red, #a6192e); }
    .afsel-ms-empty { padding: 8px 10px; font-size: 12px; color: var(--mz-muted, #6b747d); }
</style>
<script>
    window.afselMultiSelect = function (select) {
        if (select._afselMS) return select._afselMS;

        const uid = 'afsel-ms-' + Math.random().toString(36).slice(2, 8);
        const unit = select.dataset.unit || 'item';
        const placeholder = select.dataset.placeholder || 'Semua';
        const options = () => Array.from(select.options).filter(o => o.value !== '' && !o.disabled);
        const label = o => o.dataset.label || o.text;
        const norm = s => (s || '').toLowerCase();

        const wrap = document.createElement('div');
        wrap.className = 'afsel-ms';
        wrap.innerHTML = `
            <button type="button" class="form-select form-select-sm afsel-ms-toggle" aria-haspopup="listbox" aria-expanded="false" aria-controls="${uid}-panel">
                <span class="afsel-ms-text"></span><span class="afsel-ms-badge" hidden></span>
            </button>
            <button type="button" class="afsel-ms-clear" aria-label="Kosongkan pilihan" hidden><i class="bi bi-x-lg"></i></button>
            <div class="afsel-ms-panel" id="${uid}-panel" hidden>
                <div class="afsel-ms-search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="text" class="form-control form-control-sm" autocomplete="off" placeholder="Cari ${unit} (nama / kode)"
                           role="combobox" aria-autocomplete="list" aria-expanded="true" aria-controls="${uid}">
                </div>
                <div class="afsel-ms-actions">
                    <button type="button" data-act="all">Pilih semua</button>
                    <span class="afsel-ms-count"></span>
                    <button type="button" data-act="none">Kosongkan</button>
                </div>
                <ul class="afsel-ms-list" id="${uid}" role="listbox" aria-multiselectable="true"></ul>
            </div>`;
        select.parentNode.insertBefore(wrap, select);
        wrap.appendChild(select);
        select.hidden = true;
        select.tabIndex = -1;

        const toggle = wrap.querySelector('.afsel-ms-toggle');
        const text = wrap.querySelector('.afsel-ms-text');
        const badge = wrap.querySelector('.afsel-ms-badge');
        const clearBtn = wrap.querySelector('.afsel-ms-clear');
        const panel = wrap.querySelector('.afsel-ms-panel');
        const input = panel.querySelector('input');
        const list = panel.querySelector('ul');
        const count = panel.querySelector('.afsel-ms-count');
        const btnAll = panel.querySelector('[data-act="all"]');
        const btnNone = panel.querySelector('[data-act="none"]');
        if (select.id) {
            document.querySelectorAll(`label[for="${select.id}"]`).forEach(l => l.setAttribute('for', select.id + '-toggle'));
            toggle.id = select.id + '-toggle';
        }
        if (select.getAttribute('aria-label')) toggle.setAttribute('aria-label', select.getAttribute('aria-label'));

        let items = [];
        let active = -1;

        const highlight = (value, q) => {
            const frag = document.createDocumentFragment();
            const i = q ? norm(value).indexOf(q) : -1;
            if (i < 0) { frag.append(value); return frag; }
            const m = document.createElement('mark');
            m.textContent = value.slice(i, i + q.length);
            frag.append(value.slice(0, i), m, value.slice(i + q.length));
            return frag;
        };

        function render() {
            const q = norm(input.value.trim());
            items = options().filter(o => !q || norm(o.text).includes(q) || norm(o.value).includes(q) || norm(o.dataset.code).includes(q));
            list.innerHTML = '';
            if (!items.length) list.innerHTML = '<li class="afsel-ms-empty">Tidak ada yang cocok.</li>';
            items.forEach((o, idx) => {
                const li = document.createElement('li');
                li.className = 'afsel-ms-item' + (o.selected ? ' is-selected' : '');
                li.id = `${uid}-${idx}`;
                li.setAttribute('role', 'option');
                li.setAttribute('aria-selected', o.selected);
                const cb = document.createElement('input');
                cb.type = 'checkbox';
                cb.checked = o.selected;
                cb.tabIndex = -1;
                cb.setAttribute('aria-hidden', 'true');
                const name = document.createElement('span');
                name.append(highlight(label(o), q));
                li.append(cb, name);
                if (o.dataset.code) {
                    const code = document.createElement('small');
                    code.append(highlight(o.dataset.code, q));
                    li.append(code);
                }
                li.addEventListener('mousedown', e => { e.preventDefault(); setActive(idx); flip(o); });
                list.append(li);
            });
            btnAll.textContent = q ? `Pilih hasil cari (${items.length})` : 'Pilih semua';
            refresh();
            setActive(Math.min(active, items.length - 1));
        }

        /** Perbarui centang daftar yang sedang tampil tanpa menggambar ulang (scroll & elemen tetap). */
        function refresh() {
            list.querySelectorAll('.afsel-ms-item').forEach((li, i) => {
                const on = !!items[i]?.selected;
                li.classList.toggle('is-selected', on);
                li.setAttribute('aria-selected', on);
                li.querySelector('input').checked = on;
            });
            btnAll.disabled = !items.length || items.every(o => o.selected);
        }

        function setActive(idx) {
            active = idx;
            list.querySelectorAll('.afsel-ms-item').forEach((li, i) => li.classList.toggle('is-active', i === idx));
            const el = list.children[idx];
            input.setAttribute('aria-activedescendant', el && el.id ? el.id : '');
            if (el) el.scrollIntoView({ block: 'nearest' });
        }

        function changed() {
            select.dispatchEvent(new Event('change', { bubbles: true }));
            sync();
            if (!panel.hidden) refresh();
        }

        function flip(o) { o.selected = !o.selected; changed(); }

        function sync() {
            const chosen = options().filter(o => o.selected);
            text.classList.toggle('is-placeholder', !chosen.length);
            text.textContent = !chosen.length ? placeholder : (chosen.length === 1 ? label(chosen[0]) : `${chosen.length} ${unit} dipilih`);
            toggle.title = chosen.map(label).join(', ');
            badge.hidden = chosen.length < 2;
            badge.textContent = chosen.length;
            clearBtn.hidden = !chosen.length;
            wrap.classList.toggle('has-value', chosen.length > 0);
            count.textContent = `${chosen.length} dari ${options().length} dipilih`;
            btnNone.disabled = !chosen.length;
        }

        function open() {
            if (!panel.hidden) return;
            panel.hidden = false;
            toggle.setAttribute('aria-expanded', 'true');
            input.value = '';
            active = -1;
            render();
            input.focus();
        }
        function close(focusToggle) {
            if (panel.hidden) return;
            panel.hidden = true;
            toggle.setAttribute('aria-expanded', 'false');
            if (focusToggle) toggle.focus();
        }

        toggle.addEventListener('click', () => (panel.hidden ? open() : close(true)));
        toggle.addEventListener('keydown', e => { if (e.key === 'ArrowDown') { e.preventDefault(); open(); } });
        clearBtn.addEventListener('click', () => { options().forEach(o => { o.selected = false; }); changed(); toggle.focus(); });
        btnAll.addEventListener('click', () => { items.forEach(o => { o.selected = true; }); changed(); input.focus(); });
        btnNone.addEventListener('click', () => { options().forEach(o => { o.selected = false; }); changed(); input.focus(); });
        input.addEventListener('input', () => { active = 0; render(); });
        input.addEventListener('keydown', e => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                setActive(Math.max(0, Math.min(items.length - 1, active + (e.key === 'ArrowDown' ? 1 : -1))));
            } else if (e.key === 'Enter') {
                e.preventDefault();   // jangan submit form saat memilih
                if (items[active]) flip(items[active]);
            } else if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                close(true);
            } else if (e.key === 'Tab') {
                close(false);
            }
        });
        // composedPath: tetap benar walau elemen yang diklik sudah diganti selama event berjalan
        document.addEventListener('mousedown', e => { if (!e.composedPath().includes(wrap)) close(false); });
        select.addEventListener('change', sync);
        if (select.form) select.form.addEventListener('reset', () => setTimeout(sync));

        sync();

        return (select._afselMS = {
            sync,
            focus: () => toggle.focus(),
            values: () => options().filter(o => o.selected).map(o => o.value),
            setValues(values) {
                const set = new Set((values || []).map(String));
                options().forEach(o => { o.selected = set.has(o.value); });
                changed();
            },
        });
    };

    document.querySelectorAll('select[multiple][data-afsel-multi]').forEach(el => window.afselMultiSelect(el));
</script>
