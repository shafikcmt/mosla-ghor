/* Checkboxes on admin lists + the bar that acts on the ticked rows (admin/partials/bulk-bar). */
(function () {
    const bar = document.querySelector('[data-bulk]');
    const rows = [...document.querySelectorAll('tr[data-bulk-id]')];
    if (!bar || !rows.length) return;
    const table = rows[0].closest('table'), select = bar.querySelector('select');
    let last = null;

    const cell = (tag, label) => {
        const el = document.createElement(tag), box = document.createElement('input');
        el.className = 'ad-pick';
        box.type = 'checkbox';
        box.setAttribute('aria-label', label);
        el.append(box);
        return [el, box];
    };
    const [headCell, all] = cell('th', 'সব নির্বাচন');
    table.tHead.rows[0].prepend(headCell);
    const picks = rows.map(row => {
        const [td, box] = cell('td', 'এই সারি নির্বাচন');
        box.value = row.dataset.bulkId;
        row.prepend(td);
        return box;
    });
    const chosen = () => rows.filter((row, i) => picks[i].checked);

    function sync() {
        const n = chosen().length;
        rows.forEach((row, i) => row.classList.toggle('is-picked', picks[i].checked));
        bar.hidden = n === 0;
        bar.querySelector('[data-bulk-count]').textContent = n;
        all.checked = n === rows.length;
        all.indeterminate = n > 0 && n < rows.length;
    }
    all.addEventListener('change', () => { picks.forEach(p => { p.checked = all.checked; }); sync(); });
    picks.forEach((box, i) => box.addEventListener('click', e => {
        // Shift + click ticks everything in between.
        if (e.shiftKey && last !== null) for (let k = Math.min(i, last); k <= Math.max(i, last); k++) picks[k].checked = box.checked;
        last = i;
        sync();
    }));
    bar.querySelector('[data-bulk-clear]').addEventListener('click', () => { picks.forEach(p => { p.checked = false; }); sync(); });
    // The browser may restore old ticks after "Back".
    window.addEventListener('pageshow', sync);

    bar.addEventListener('submit', e => {
        const del = e.submitter && e.submitter.dataset.bulkAction === 'delete';
        const picked = chosen(), warn = picked.filter(r => r.dataset.bulkWarn).map(r => r.dataset.bulkWarn);
        if (!del && !select.value) { e.preventDefault(); select.focus(); return; }
        const what = del ? e.submitter.textContent.trim() : select.selectedOptions[0].text;
        if (!confirm(picked.length + 'টিতে একসাথে করবেন: ' + what + '?' + (del && warn.length ? '\n\nসাবধান: ' + warn.join(', ') : ''))) { e.preventDefault(); return; }
        bar.querySelectorAll('[data-bulk-hidden]').forEach(x => x.remove());
        const add = (name, value) => { const x = document.createElement('input'); x.type = 'hidden'; x.name = name; x.value = value; x.dataset.bulkHidden = ''; bar.append(x); };
        picked.forEach(r => add('ids[]', r.dataset.bulkId));
        select.disabled = del;
        if (del) add('action', 'delete');
        setTimeout(() => { select.disabled = false; });
    });
    sync();
})();
