/* PlantCare – small amount of plain JavaScript used everywhere */
document.addEventListener('DOMContentLoaded', function () {

    // Show toasts queued by the server
    document.querySelectorAll('.pm-toast').forEach(function (el) {
        bootstrap.Toast.getOrCreateInstance(el).show();
    });

    // Confirm dialogs: <form data-confirm="Are you sure?">
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (!confirm(form.getAttribute('data-confirm'))) {
                e.preventDefault();
            }
        });
    });

    // Demo login buttons (local environment only)
    document.querySelectorAll('.demo-login').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.querySelector('input[name=email]').value = btn.dataset.email;
            document.querySelector('input[name=password]').value = 'password';
        });
    });

    // Auto-submit filter selects: <select data-autosubmit>
    document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
        el.addEventListener('change', function () { el.closest('form').submit(); });
    });

    // Show/hide blocks based on a select value: data-toggle-target="#id" data-toggle-values="a,b"
    document.querySelectorAll('[data-toggle-target]').forEach(function (el) {
        var update = function () {
            var target = document.querySelector(el.dataset.toggleTarget);
            if (!target) return;
            var values = el.dataset.toggleValues.split(',');
            var current = el.type === 'checkbox' ? (el.checked ? '1' : '0') : el.value;
            target.style.display = values.indexOf(current) >= 0 ? '' : 'none';
        };
        el.addEventListener('change', update);
        update();
    });

    // Dynamic repeating rows: container with data-repeater, template in <template>, add button [data-repeater-add]
    document.querySelectorAll('[data-repeater-add]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var container = document.querySelector(btn.dataset.repeaterAdd);
            var template = container.querySelector('template');
            var index = container.querySelectorAll('.repeater-row').length;
            var html = template.innerHTML.replace(/__INDEX__/g, index);
            container.insertAdjacentHTML('beforeend', html);
        });
    });
    document.addEventListener('click', function (e) {
        if (e.target.closest('[data-repeater-remove]')) {
            e.target.closest('.repeater-row').remove();
        }
    });

    // Simple cost total: inputs with data-sum="group" and output [data-sum-total="group"]
    document.querySelectorAll('[data-sum]').forEach(function (input) {
        input.addEventListener('input', function () {
            var group = input.dataset.sum;
            var total = 0;
            document.querySelectorAll('[data-sum="' + group + '"]').forEach(function (i) { total += parseFloat(i.value) || 0; });
            document.querySelectorAll('[data-sum-total="' + group + '"]').forEach(function (o) {
                if (o.tagName === 'INPUT') { o.value = total.toFixed(2); } else { o.textContent = total.toFixed(2); }
            });
        });
    });

    // Department picker that narrows machine and process lists: data-dept-filter="#machine,#process"
    document.querySelectorAll('[data-dept-filter]').forEach(function (dept) {
        var lists = Array.from(document.querySelectorAll(dept.dataset.deptFilter)).map(function (el) {
            return { el: el, options: Array.from(el.options) };
        });
        var update = function () {
            lists.forEach(function (list) {
                var chosen = list.el.value;
                list.el.replaceChildren.apply(list.el, list.options.filter(function (o) { return !o.value || !dept.value || !o.dataset.dept || o.dataset.dept === dept.value; }));
                list.el.value = chosen;
                if (list.el.selectedIndex < 0) list.el.selectedIndex = 0;
            });
        };
        dept.addEventListener('change', update);
        update();
    });

    // Running time on the "running now" cards, updated every half minute
    var clocks = document.querySelectorAll('[data-since]');
    if (clocks.length) {
        setInterval(function () {
            clocks.forEach(function (el) {
                var m = Math.floor((Date.now() - new Date(el.dataset.since)) / 60000);
                el.textContent = m < 60 ? m + 'm' : m < 1440 ? Math.floor(m / 60) + 'h ' + (m % 60) + 'm' : Math.floor(m / 1440) + 'd ' + Math.floor((m % 1440) / 60) + 'h';
            });
        }, 30000);
    }

    // Period picker on the dashboard: a fixed period loads at once, "Choose dates" shows two date boxes
    document.querySelectorAll('[data-period]').forEach(function (el) {
        el.addEventListener('change', function () {
            var dates = el.form.querySelector('[data-dates]'), own = el.value === 'custom';
            dates.hidden = !own;
            dates.querySelectorAll('input').forEach(function (i) { i.disabled = !own; });
            if (!own) el.form.submit();
        });
    });

    // Long lists (hundreds of machines) get a search box. The real select stays in place, so forms,
    // validation and other scripts keep working. Add data-plain to leave a select alone.
    var open = null;
    function closePicker() { if (open) { open.panel.hidden = true; open.button.setAttribute('aria-expanded', 'false'); open = null; } }
    document.querySelectorAll('select:not([multiple]):not([data-plain])').forEach(function (select) {
        if (select.options.length <= 12) return;
        var box = document.createElement('div'), button = document.createElement('button'), panel = document.createElement('div'), search = document.createElement('input'), list = document.createElement('div');
        box.className = 'picker ' + (select.classList.contains('w-auto') ? 'w-auto' : ''); button.type = 'button'; button.className = select.className.replace('w-auto', '') + ' picker-btn'; button.setAttribute('aria-expanded', 'false');
        panel.className = 'picker-panel'; panel.hidden = true; search.type = 'search'; search.className = 'form-control'; search.placeholder = 'Type to search…'; search.setAttribute('aria-label', 'Search the list'); list.className = 'picker-list'; list.setAttribute('role', 'listbox');
        var name = select.getAttribute('aria-label') || (select.labels[0] ? select.labels[0].textContent : '');
        select.parentNode.insertBefore(box, select); box.append(button, panel, select); panel.append(search, list);
        select.classList.add('picker-real'); select.tabIndex = -1;
        select.addEventListener('focus', function () { button.focus(); });
        if (select.labels[0]) select.labels[0].addEventListener('click', function (e) { e.preventDefault(); button.focus(); });

        function label() { var o = select.options[select.selectedIndex]; button.textContent = o ? o.text : ''; button.setAttribute('aria-label', name + ': ' + button.textContent); }
        function fill() {
            var words = search.value.toLowerCase().split(/\s+/).filter(Boolean), shown = 0;
            list.replaceChildren();
            Array.from(select.options).forEach(function (o) {
                var text = o.text.toLowerCase();
                if (o.hidden || shown >= 100 || !words.every(function (w) { return text.indexOf(w) >= 0; })) return;
                var item = document.createElement('button'); item.type = 'button'; item.textContent = o.text; item.setAttribute('role', 'option'); item.setAttribute('aria-selected', o.selected); if (o.selected) item.className = 'on';
                item.addEventListener('click', function () { select.value = o.value; closePicker(); button.focus(); select.dispatchEvent(new Event('change', { bubbles: true })); });
                list.append(item); shown++;
            });
            if (!shown) { var none = document.createElement('p'); none.textContent = 'Nothing found'; list.append(none); }
        }
        button.addEventListener('click', function () {
            var again = open && open.panel === panel; closePicker(); if (again) return;
            search.value = ''; fill(); panel.hidden = false; button.setAttribute('aria-expanded', 'true'); open = { panel: panel, button: button }; search.focus();
            var on = list.querySelector('.on'); if (on) list.scrollTop = on.offsetTop - 60;
        });
        search.addEventListener('input', fill);
        panel.addEventListener('keydown', function (e) {
            var items = Array.from(list.querySelectorAll('button')), at = items.indexOf(document.activeElement);
            if (e.key === 'Escape') { closePicker(); button.focus(); }
            else if (e.key === 'ArrowDown' && items.length) { e.preventDefault(); items[Math.min(at + 1, items.length - 1)].focus(); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); at > 0 ? items[at - 1].focus() : search.focus(); }
            else if (e.key === 'Enter' && document.activeElement === search) { e.preventDefault(); if (items[0]) items[0].click(); }
        });
        // Other scripts may change the value or the list, so the label is refreshed after every change on the page
        document.addEventListener('change', function () { setTimeout(label, 0); });
        label();
    });
    document.addEventListener('click', function (e) { if (open && !e.target.closest('.picker')) closePicker(); });

    // On a phone every table row becomes a small card, with the column name beside each value
    document.querySelectorAll('.table-responsive > table:not(.no-stack):not(.heat)').forEach(function (table) {
        var heads = Array.from(table.querySelectorAll('thead tr:last-child th')).map(function (th) { return th.textContent.trim(); });
        if (!heads.length) return;
        table.classList.add('stacked');
        table.querySelectorAll('tbody tr, tfoot tr').forEach(function (tr) { Array.from(tr.children).forEach(function (td, i) {
                td.setAttribute('data-label', heads[i] || '');
                if (td.hasAttribute('colspan')) return;
                var cell = document.createElement('div'); cell.className = 'cell'; cell.append.apply(cell, Array.from(td.childNodes)); td.append(cell); // name on the left, everything else together
            }); });
    });

    // Lists where lines can be added (purchase items, meeting points)
    document.querySelectorAll('[data-item-add]').forEach(function (add) {
        var box = document.getElementById('items'), next = box.children.length;
        add.addEventListener('click', function () {
            var line = box.lastElementChild.cloneNode(true), n = next++;
            line.querySelectorAll('input').forEach(function (i) { i.name = i.name.replace(/\[\d+\]/, '[' + n + ']'); i.value = ''; });
            box.append(line); line.querySelector('input').focus();
        });
        box.addEventListener('click', function (e) {
            if (!e.target.closest('[data-item-remove]')) return;
            var line = e.target.closest('[data-item]');
            if (box.children.length > 1) line.remove(); else line.querySelectorAll('input').forEach(function (i) { i.value = ''; });
        });
        // A name from the list brings its tool or spare part along, so the stock is updated later
        box.addEventListener('input', function (e) {
            if (!e.target.matches('[list=things]')) return;
            var line = e.target.closest('[data-item]'), known = Array.from(document.querySelectorAll('#things option')).find(function (o) { return o.value === e.target.value; });
            line.querySelector('[name$="[tool_id]"]').value = known && known.dataset.tool || '';
            line.querySelector('[name$="[spare_id]"]').value = known && known.dataset.spare || '';
            if (known && known.dataset.unit) line.querySelector('[name$="[unit]"]').value = known.dataset.unit;
        });
    });

    // Daily register: readings open after a tick, the note only for a problem
    // Daily register: a tick, "Off today" and a problem exclude each other
    document.querySelectorAll('[data-tick]').forEach(function (row) {
        var ok = row.querySelector('[name$="[ok]"]'), off = row.querySelector('[name$="[off]"]'), note = row.querySelector('[name$="[note]"]');
        var paint = function () { row.className = 'tick-row ' + (off.checked ? 'is-off' : ok.checked ? 'is-ok' : note.value.trim() ? 'is-problem' : ''); };
        ok.addEventListener('change', function () { if (ok.checked) off.checked = false; paint(); });
        off.addEventListener('change', function () { if (off.checked) ok.checked = false; paint(); });
        note.addEventListener('input', paint);
    });
    document.querySelectorAll('[data-tick-all]').forEach(function (b) {
        b.addEventListener('click', function () {
            b.closest('.card').querySelectorAll('[data-tick]').forEach(function (row) {
                var ok = row.querySelector('[name$="[ok]"]');
                // Lines with a remark or "Off today" are left as they are
                if (ok.checked || row.querySelector('[name$="[off]"]').checked || row.querySelector('[name$="[note]"]').value.trim()) return;
                ok.checked = true; ok.dispatchEvent(new Event('change', { bubbles: true }));
            });
        });
    });

    // Start a machine: one window, filled for the machine that was tapped
    var startBox = document.getElementById('startModal');
    if (startBox) {
        var machines = JSON.parse(startBox.dataset.machines || '{}');
        var openStart = function (id) {
            var m = machines[id]; if (!m) return;
            startBox.querySelector('[data-id]').value = id;
            startBox.querySelector('[data-name]').textContent = m.name;
            startBox.querySelector('[data-department]').textContent = m.department || '';
            startBox.querySelector('[data-capacity]').textContent = m.code + ' · ' + m.capacity;
            var list = startBox.querySelector('[data-process-list]'), find = startBox.querySelector('[data-process-search]');
            list.replaceChildren.apply(list, m.processes.map(function (p) {
                var label = document.createElement('label'), input = document.createElement('input'), text = document.createElement('span'), name = document.createElement('strong'), size = document.createElement('small');
                input.type = 'radio'; input.name = 'process_id'; input.value = p.id; input.checked = m.processes.length === 1; input.required = true;
                input.addEventListener('change', function () { var l = startBox.querySelector('[name=labour_count]'); if (l && p.labour) l.value = p.labour; }); if (input.checked && p.labour) startBox.querySelector('[name=labour_count]').value = p.labour;
                name.textContent = p.name; size.textContent = p.capacity; text.append(name, size); label.append(input, text);
                return label;
            }));
            startBox.querySelector('[data-process-box]').hidden = !m.processes.length;
            find.hidden = m.processes.length < 8; find.value = '';
            bootstrap.Modal.getOrCreateInstance(startBox).show();
        };
        startBox.querySelector('[data-process-search]').addEventListener('input', function (e) {
            var q = e.target.value.toLowerCase();
            startBox.querySelectorAll('[data-process-list] label').forEach(function (l) { l.hidden = l.textContent.toLowerCase().indexOf(q) < 0; });
        });
        document.querySelectorAll('[data-start]').forEach(function (b) { b.addEventListener('click', function () { openStart(b.dataset.start); }); });
        if (startBox.dataset.old) openStart(startBox.dataset.old);
    }
    // "Full" / "Half": writes that amount in the box, in the machine's own unit
    document.querySelectorAll('[data-fill]').forEach(function (b) {
        b.addEventListener('click', function () {
            var box = document.querySelector(b.dataset.fill); box.value = b.dataset.value;
            var unit = box.parentNode.querySelector('select'); if (unit) unit.selectedIndex = 0;
            box.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });
    // Stop form: shows the efficiency while the amount and the hours are typed
    document.querySelectorAll('form[data-rate]').forEach(function (form) {
        var rate = parseFloat(form.dataset.rate), out = form.querySelector('[data-calc]'), opened = Date.now();
        var num = function (n) { return (n >= 100 ? Math.round(n) : Math.round(n * 100) / 100).toLocaleString('en-IN'); };
        if (!rate || !out) return;
        var show = function () {
            var box = form.querySelector('[name=output_quantity]'), unit = form.querySelector('[name=output_unit]'), typed = parseFloat(form.querySelector('[name=hours_run]').value), at = form.querySelector('[name=stopped_at]').value;
            var minutes = parseFloat(form.dataset.minutes) + (form.dataset.paused ? 0 : at ? (new Date(at) - opened) / 60000 : (Date.now() - opened) / 60000);
            var hours = typed || minutes / 60, made = parseFloat(box.value) * parseFloat(unit.selectedOptions[0].dataset.factor || 1), should = rate * hours;
            out.hidden = !(made >= 0 && hours > 0);
            if (out.hidden) return;
            out.querySelector('[data-hours]').textContent = num(hours) + ' h'; out.querySelector('[data-should]').textContent = num(should) + ' ' + form.dataset.unit;
            out.querySelector('[data-made]').textContent = num(made) + ' ' + form.dataset.unit; out.querySelector('[data-eff]').textContent = Math.round(made / should * 1000) / 10 + '%';
            out.querySelector('[data-check-it]').hidden = made / should <= 1.5;
        };
        form.addEventListener('input', show); form.addEventListener('change', show);
    });
    // Links to a tab of a page, e.g. a machine's processes
    if (location.hash.indexOf('#tab-') === 0) {
        var tab = document.querySelector('[data-bs-target="' + location.hash + '"]');
        if (tab) bootstrap.Tab.getOrCreateInstance(tab).show();
    }

    // Long multiple choice list: search and tick instead of holding Ctrl
    document.querySelectorAll('select[data-many]').forEach(function (select) {
        var box = document.createElement('div'), search = document.createElement('input'), list = document.createElement('div');
        box.className = 'many'; search.type = 'search'; search.className = 'form-control mb-2'; search.placeholder = 'Type to search…'; list.className = 'many-list';
        Array.from(select.options).forEach(function (o) {
            var l = document.createElement('label'), c = document.createElement('input'); c.type = 'checkbox'; c.checked = o.selected; c.addEventListener('change', function () { o.selected = c.checked; });
            l.append(c, ' ' + o.text); l.dataset.text = o.text.toLowerCase(); (o.selected ? list.prepend : list.append).call(list, l);
        });
        search.addEventListener('input', function () { var q = search.value.toLowerCase(); Array.from(list.children).forEach(function (l) { l.hidden = l.dataset.text.indexOf(q) < 0; }); });
        search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
        box.append(search, list); select.hidden = true; select.after(box);
    });

    // Parts of a form that belong to one choice: [data-show-for] holds the radios, [data-for="value"] the parts
    document.querySelectorAll('[data-show-for]').forEach(function (box) {
        var form = box.closest('form'), show = function () {
            var on = box.querySelector('input:checked');
            form.querySelectorAll('[data-for]').forEach(function (el) { el.hidden = !on || el.dataset.for.split(',').indexOf(on.value) < 0; });
        };
        box.addEventListener('change', show); show();
    });

    // Move a line of a list up or down
    document.querySelectorAll('[data-move]').forEach(function (b) {
        b.addEventListener('click', function () { var r = b.closest('tr'), o = b.dataset.move === 'up' ? r.previousElementSibling : r.nextElementSibling; if (o) { b.dataset.move === 'up' ? o.before(r) : o.after(r); b.focus(); } });
    });
    document.querySelectorAll('[data-show-more]').forEach(function (b) {
        b.addEventListener('click', function () { var f = b.closest('form'); f.querySelectorAll('[data-more]').forEach(function (r) { r.hidden = false; }); var s = f.querySelector('button[data-show-more]'); if (s) s.hidden = true; });
    });
    document.querySelectorAll('[data-check-all]').forEach(function (all) {
        all.addEventListener('change', function () { all.closest('form').querySelectorAll('tbody input[type=checkbox]').forEach(function (c) { c.checked = all.checked; }); });
    });

    // Upload box: files are collected one after another, each with its own name and kind. Big photos are
    // made smaller first, so they go through on a slow phone connection
    document.querySelectorAll('[data-files]').forEach(function (box) {
        var input = box.querySelector('input[type=file]'), list = box.querySelector('.files-list'), note = box.querySelector('.files-note'), row = box.querySelector('template'), add = box.querySelector('.files-add');
        if (!window.DataTransfer || !row) return;
        var field = box.dataset.field, max = box.dataset.max * 1024, total = box.dataset.total * 1024, most = +box.dataset.count, items = [], busy = Promise.resolve(), waiting = 0, form = input.form;
        var kinds = input.accept.split(',');
        input.classList.add('files-real'); add.hidden = false;
        input.addEventListener('focus', function () { add.classList.add('focus'); }); input.addEventListener('blur', function () { add.classList.remove('focus'); });
        function say(what, name) {
            note.hidden = !what; note.querySelectorAll('[data-note]').forEach(function (n) { n.hidden = n.dataset.note !== what; }); note.querySelector('b').textContent = name || '';
        }
        function smaller(file) {
            if (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size < 1200 * 1024 || !window.createImageBitmap) return Promise.resolve(file);
            return createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (img) {
                var part = Math.min(1, 2200 / Math.max(img.width, img.height)), c = document.createElement('canvas');
                c.width = Math.round(img.width * part); c.height = Math.round(img.height * part);
                var ctx = c.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height); ctx.drawImage(img, 0, 0, c.width, c.height);
                return new Promise(function (done) { c.toBlob(function (b) { done(b && b.size < file.size ? new File([b], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file); }, 'image/jpeg', .85); });
            }).catch(function () { return file; });
        }
        function paint() {
            var bag = new DataTransfer(); items.forEach(function (i) { bag.items.add(i.file); }); input.files = bag.files;
            items.forEach(function (i, n) {
                i.row.querySelector('input').name = 'file_names[' + field + '][' + n + ']';
                var kind = i.row.querySelector('select'); if (kind) kind.name = 'file_types[' + field + '][' + n + ']';
            });
        }
        function take(file) {
            var size = items.reduce(function (s, i) { return s + i.file.size; }, 0);
            if (kinds.indexOf('.' + file.name.split('.').pop().toLowerCase()) < 0) return say('kind', file.name);
            if (file.size > max) return say('big', file.name);
            if (items.length >= most || (total && size + file.size > total)) return say('many');
            var line = row.content.firstElementChild.cloneNode(true), item = { file: file, row: line }, kind = line.querySelector('select');
            line.querySelector('input').value = /^(image|img[-_ ]?\d*|dsc[-_ ]?\d*|photo|pxl.*|\d[\d_-]*|whatsapp image.*)$/i.test(file.name.replace(/\.\w+$/, '')) ? '' : file.name.replace(/\.\w+$/, '');
            if (/^image\//.test(file.type)) { var pic = document.createElement('img'); pic.alt = ''; pic.src = URL.createObjectURL(file); line.querySelector('.files-pic').replaceChildren(pic); }
            else if (kind && kind.value === 'photo') kind.value = 'document';
            line.querySelector('button').addEventListener('click', function () { items.splice(items.indexOf(item), 1); line.remove(); say(); paint(); });
            line.querySelector('input').addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
            items.push(item); list.append(line); paint();
        }
        input.addEventListener('change', function () {
            var chosen = Array.from(input.files); say(); waiting++; paint();
            busy = chosen.reduce(function (before, file) { return before.then(function () { return smaller(file); }).then(take); }, busy).then(function () { waiting--; });
        });
        // Sent before all photos are ready: wait, then send
        if (form) form.addEventListener('submit', function (e) {
            if (!waiting || e.defaultPrevented) return;
            e.preventDefault(); var by = e.submitter; busy.then(function () { form.requestSubmit(by || undefined); });
        });
    });

    // Filters take a whole phone screen, so they start closed there
    if (window.matchMedia('(max-width: 767.98px)').matches) {
        document.querySelectorAll('form.filter-bar').forEach(function (form) {
            if (form.querySelectorAll('input:not([type=hidden]), select').length < 3) return;
            var b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-light border mb-3'; b.innerHTML = '<i class="bi bi-funnel"></i> '; b.append(document.documentElement.lang === 'hi' ? 'खोजें या छाँटें' : 'Search or filter');
            form.hidden = true; form.before(b); b.addEventListener('click', function () { form.hidden = !form.hidden; });
        });
    }
});
