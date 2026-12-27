/* ElementCleaner */
(function () {
    'use strict';
    var $ = function (id) { return document.getElementById(id); };
    var all = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };

    // the manager can switch between light and dark while the module is open
    function theme() {
        var modes = ['', 'lightness', 'light', 'dark', 'darkness'];
        var m = document.cookie.match(/(?:EVO|MODX)_themeMode=(\d)/);
        if (m && modes[m[1]]) {
            [document.documentElement, document.body].forEach(function (el) {
                modes.slice(1).forEach(function (c) { el.classList.toggle(c, c === modes[m[1]]); });
            });
        }
    }
    theme();
    window.addEventListener('focus', theme);
    window.addEventListener('storage', theme);

    all('form[data-ask]').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            if (!window.confirm(f.getAttribute('data-ask'))) { e.preventDefault(); }
        });
    });
    if ($('ecConfirm')) { confirmPage(); }

    // summary before deleting: only what is ticked is deleted
    function confirmPage() {
        var form = $('ecConfirm'), byKey = {};
        var groups = all('.ec-group').map(function (g) {
            return { check: g.querySelector('.ec-group-check'), n: g.querySelector('.ec-group-n'), items: all('.ec-item', g).map(function (tr) {
                var it = { el: tr, key: tr.getAttribute('data-key'), tick: tr.querySelector('.ec-tick'), by: tr.querySelector('.ec-by'),
                    out: +tr.getAttribute('data-out'), refs: all('[data-ref]', tr), auto: false };
                byKey[it.key] = it;
                return it;
            }) };
        });
        var items = groups.reduce(function (list, g) { return list.concat(g.items); }, []);
        items.forEach(function (it) { it.warned = it.el.classList.contains('ec-warned'); it.auto = it.warned; });

        // an element is in use while one of its callers stays: outside the selection, or here but not ticked
        function inUse(it) {
            return it.out > 0 || it.refs.some(function (r) { return !byKey[r.getAttribute('data-ref')].tick.checked; });
        }

        // keeping an element keeps what it calls too, until the user decides otherwise
        function settle(clicked) {
            var again = true, guard = items.length + 2;
            while (again && guard--) {
                again = false;
                items.forEach(function (it) {
                    var now = inUse(it);
                    if (now === it.warned) { return; }
                    it.warned = now;
                    again = true;
                    if (clicked.indexOf(it) !== -1) { return; }
                    if (now && it.tick.checked) { it.tick.checked = false; it.auto = true; }
                    else if (!now && it.auto) { it.tick.checked = true; it.auto = false; }
                });
            }
            draw();
        }

        function draw() {
            var sel = {}, n = 0, warned = 0;
            items.forEach(function (it) {
                it.el.classList.toggle('ec-warned', it.warned);
                it.el.classList.toggle('ec-kept', !it.tick.checked);
                if (it.by) { it.by.hidden = !it.warned; }
                it.refs.forEach(function (r) { r.hidden = byKey[r.getAttribute('data-ref')].tick.checked; });
                if (it.warned) { warned++; }
                if (it.tick.checked) {
                    n++;
                    var k = it.key.split(':');
                    (sel[k[0]] = sel[k[0]] || []).push(k[1]);
                }
            });
            groups.forEach(function (g) {
                var on = g.items.filter(function (it) { return it.tick.checked; }).length;
                g.n.textContent = on + '/' + g.items.length;
                g.check.checked = on === g.items.length;
                g.check.indeterminate = on > 0 && on < g.items.length;
            });
            form.elements.ec_sel.value = Object.keys(sel).map(function (t) { return t + ':' + sel[t].join(','); }).join('|');
            ['ecTitle', 'ecWarnText'].forEach(function (id) {
                $(id).textContent = $(id).getAttribute('data-text').replace('{n}', id === 'ecTitle' ? n : warned);
            });
            $('ecWarnBox').hidden = !warned;
            $('ecGoN').textContent = n;
            $('ecGo').disabled = !n;
        }

        function tick(list, on) {
            list.forEach(function (it) { it.tick.checked = on; it.auto = false; });
            settle(list);
        }

        items.forEach(function (it) { it.tick.addEventListener('change', function () { tick([it], it.tick.checked); }); });
        groups.forEach(function (g) { g.check.addEventListener('change', function () { tick(g.items, g.check.checked); }); });
        [['ecTickWarned', true], ['ecUntickWarned', false]].forEach(function (b) {
            $(b[0]).addEventListener('click', function (e) {
                e.preventDefault();
                tick(items.filter(function (it) { return it.warned; }), b[1]);
            });
        });
        form.addEventListener('submit', function () { $('ecGo').disabled = true; });
        $('ecBack').addEventListener('click', function (e) {
            if (history.length > 1) { e.preventDefault(); history.back(); }
        });
        draw();
    }

    if (!$('ecForm')) { return; }

    var cats = all('.ec-cat[data-cat]').map(function (el) {
        return { el: el, id: el.getAttribute('data-cat'), check: el.querySelector('.ec-cat-check'), n: el.querySelector('.ec-cat-n'),
            arrow: el.querySelector('.ec-arrow'), types: all('.ec-type', el), rows: all('.ec-el', el).map(function (tr) {
                return { el: tr, check: tr.querySelector('.ec-check'), type: tr.getAttribute('data-type'),
                    name: tr.getAttribute('data-name').toLowerCase(), desc: tr.getAttribute('data-desc').toLowerCase(),
                    off: tr.getAttribute('data-off'), date: tr.getAttribute('data-date'), usage: tr.getAttribute('data-usage'), shown: true };
            }) };
    });

    var total = cats.reduce(function (n, c) { return n + c.rows.length; }, 0);

    function open(c, on) {
        c.el.classList.toggle('ec-closed', !on);
        c.arrow.setAttribute('aria-expanded', on);
        c.arrow.firstElementChild.className = 'fa fa-fw ' + (on ? 'fa-angle-down' : 'fa-angle-right');
    }

    function matcher() {
        var q = $('ecSearch').value.trim().toLowerCase(), mode = $('ecMode').value;
        if (!q) { return function () { return true; }; }
        if (q.indexOf('*') !== -1) {
            var re = new RegExp('^' + q.replace(/[.+?^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '.*') + '$');
            return function (s) { return re.test(s); };
        }
        return function (s) {
            var p = s.indexOf(q);
            return mode === 'starts' ? p === 0 : mode === 'exact' ? s === q
                : mode === 'ends' ? s.length >= q.length && s.slice(-q.length) === q : p !== -1;
        };
    }

    function filter() {
        var match = matcher(), types = {}, cat = $('ecCat').value, status = $('ecStatus').value, date = $('ecDate').value;
        var usage = $('ecUsage') ? $('ecUsage').value : '', desc = $('ecDesc').checked, noDate = $('ecNoDate').checked, shown = 0;
        all('#ecTypes input').forEach(function (c) { types[c.value] = c.checked; });
        $('ecNoDateBox').hidden = !date;
        cats.forEach(function (c) {
            var n = 0;
            c.rows.forEach(function (r) {
                r.shown = types[r.type] && (!cat || cat === c.id) && (!status || r.off === status)
                    && (!usage || r.usage === usage) && (!date || (r.date ? r.date < date : noDate))
                    && (match(r.name) || (desc && match(r.desc)));
                r.el.hidden = !r.shown;
                if (r.shown) { n++; }
            });
            c.el.hidden = !n;
            c.types.forEach(function (t) { t.hidden = !t.querySelector('.ec-el:not([hidden])'); });
            shown += n;
        });
        // a big site starts with the categories closed: a filter opens what it finds
        if (shown && shown <= 200 && shown < total) {
            cats.forEach(function (c) { if (!c.el.hidden) { open(c, true); } });
        }
        $('ecShown').textContent = shown;
        $('ecNoMatch').hidden = shown > 0;
        count();
    }

    function count() {
        var n = 0, hidden = 0;
        cats.forEach(function (c) {
            var can = 0, on = 0, sel = 0;
            c.rows.forEach(function (r) {
                if (!r.check) { return; }
                r.el.classList.toggle('ec-on', r.check.checked);
                if (r.check.checked) { n++; sel++; if (!r.shown) { hidden++; } }
                if (r.shown) { can++; if (r.check.checked) { on++; } }
            });
            c.n.textContent = sel + '/' + c.rows.length;
            c.el.classList.toggle('ec-has-sel', sel > 0);
            c.check.disabled = !can;
            c.check.checked = can > 0 && on === can;
            c.check.indeterminate = on > 0 && on < can;
        });
        n += all('.ec-emptycat:checked').length;
        $('ecSelected').textContent = n;
        $('ecHidden').hidden = !hidden;
        $('ecHidden').textContent = $('ecHidden').getAttribute('data-text').replace('{n}', hidden);
        $('ecDelete').classList.toggle('disabled', !n);
    }

    // only the shown elements: a filter never selects what it hides
    function select(c, on) {
        c.rows.forEach(function (r) { if (r.check && r.shown) { r.check.checked = on; } });
    }

    function click(id, fn) {
        $(id).addEventListener('click', function (e) { e.preventDefault(); fn(); });
    }

    [$('ecFilters'), $('ecTypes')].forEach(function (el) {
        el.addEventListener('input', filter);
        el.addEventListener('change', filter);
    });
    cats.forEach(function (c) {
        c.check.addEventListener('change', function () { select(c, c.check.checked); count(); });
        c.el.querySelector('.ec-cat-head').addEventListener('click', function (e) {
            if (e.target !== c.check) { open(c, c.el.classList.contains('ec-closed')); }
        });
    });
    // shift + click selects a range
    var last = null;
    document.addEventListener('click', function (e) {
        var t = e.target;
        if (!t.classList || !t.classList.contains('ec-check')) { return; }
        if (e.shiftKey && last && last !== t) {
            var list = all('.ec-check').filter(function (x) { return !x.closest('[hidden]') && !x.closest('.ec-closed'); });
            var a = list.indexOf(last), b = list.indexOf(t);
            if (a !== -1 && b !== -1) {
                list.slice(Math.min(a, b), Math.max(a, b) + 1).forEach(function (x) { x.checked = t.checked; });
            }
        }
        last = t;
        count();
    });
    all('.ec-emptycat').forEach(function (c) { c.addEventListener('change', count); });
    click('ecAll', function () { cats.forEach(function (c) { select(c, true); }); count(); });
    click('ecNone', function () { all('.ec-check, .ec-emptycat').forEach(function (c) { c.checked = false; }); count(); });
    click('ecExpand', function () { cats.forEach(function (c) { open(c, true); }); });
    click('ecCollapse', function () { cats.forEach(function (c) { open(c, false); }); });
    click('ecReset', function () {
        $('ecSearch').value = $('ecCat').value = $('ecStatus').value = $('ecDate').value = '';
        $('ecMode').selectedIndex = 0;
        $('ecDesc').checked = false;
        if ($('ecUsage')) { $('ecUsage').value = ''; }
        all('#ecTypes input').forEach(function (c) { c.checked = true; });
        filter();
    });
    click('ecDelete', function () {
        if ($('ecDelete').classList.contains('disabled')) { return; }
        var sel = {}, out = [];
        cats.forEach(function (c) {
            c.rows.forEach(function (r) { if (r.check && r.check.checked) { (sel[r.type] = sel[r.type] || []).push(r.check.value); } });
        });
        all('.ec-emptycat:checked').forEach(function (c) { (sel.categories = sel.categories || []).push(c.value); });
        Object.keys(sel).forEach(function (t) { out.push(t + ':' + sel[t].join(',')); });
        $('ecForm').elements.ec_sel.value = out.join('|');
        $('ecDelete').classList.add('disabled');
        $('ecForm').submit();
    });
    // the browser keeps filters and checkboxes when coming back to the page
    window.addEventListener('pageshow', filter);
    filter();
})();
