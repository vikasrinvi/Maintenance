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
});
