// Rights Manager - options page: progress of open work, tree of collections, search, selection, "Assign" dialog
(function () {
    'use strict';
    var page = document.getElementById('rm-page');
    if (!page) { return; }
    var url = page.getAttribute('data-url');
    var $ = function (id) { return document.getElementById(id); };
    var all = function (sel, root) { return [].slice.call((root || page).querySelectorAll(sel)); };

    // ---- Open work in steps; the page is loaded again when it is done ----
    var dialog = $('rm-dialog');
    var start = parseInt(page.getAttribute('data-left'), 10) || 0;
    var touched = false;
    page.addEventListener('input', function () { touched = true; });

    // Asks data.php; POST, because lists of numbers can be too long for an address
    function ask(what, values) {
        var f = new FormData($('rm-token'));
        f.append('what', what);
        Object.keys(values || {}).forEach(function (k) { f.append(k, values[k]); });
        return fetch(url, { method: 'POST', credentials: 'same-origin', body: f })
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); });
    }

    function work(failures) {
        if (!document.contains(page)) { return; } // another page was opened
        ask('work')
            .then(function (d) {
                var left = d.rules + d.resources;
                start = Math.max(start, left);
                $('rm-progress').max = start;
                $('rm-progress').value = start - left;
                if (left > 0) {
                    $('rm-work-text').textContent = 'Updating: ' + (d.rules ? d.rules + ' rule(s), ' : '') + d.resources + ' resource(s) left. You can leave this page - the ResourceSpace cron finishes the work.';
                    setTimeout(function () { work(0); }, d.busy ? 3000 : 50);
                } else if (touched || page.querySelector('dialog[open]')) {
                    $('rm-work-text').textContent = 'Done. Reload the page to see the new numbers.';
                } else {
                    // without the message of the last action
                    var u = new URL(window.location.href);
                    ['done', 'n', 'warn'].forEach(function (p) { u.searchParams.delete(p); });
                    window.location.replace(u.href);
                }
            })
            .catch(function () {
                if (failures < 3) { setTimeout(function () { work(failures + 1); }, 3000); return; }
                $('rm-work-text').textContent = 'The update stopped. Reload the page to continue; the ResourceSpace cron also continues it.';
            });
    }
    if (start > 0) {
        $('rm-work').hidden = false;
        $('rm-work-text').textContent = 'Updating...';
        work(0);
    }

    // ---- Search in the table ----
    var filter = $('rm-filter');
    if (filter) {
        filter.addEventListener('input', function () {
            var q = filter.value.trim().toLowerCase();
            all('tr[data-name]').forEach(function (tr) {
                tr.hidden = q !== '' && tr.getAttribute('data-name').indexOf(q) === -1;
                // a hidden row must not be changed together with the visible ones
                if (tr.hidden) { all('input[type=checkbox]', tr).forEach(function (c) { c.checked = false; }); }
            });
        });
    }

    // ---- Tables with cells that stay in place ----
    (function () {
        if (!page.querySelector('.rm-tree')) { return; }
        // background of the page for the cells that stay in place while the table is scrolled
        function background() {
            var bg = '';
            for (var el = page.parentElement; el && !bg; el = el.parentElement) {
                bg = getComputedStyle(el).backgroundColor;
                if (bg === 'transparent' || /^rgba\(.*,\s*0\)$/.test(bg)) { bg = ''; }
            }
            page.style.setProperty('--rm-bg', bg || '#fff');
        }
        background();
        window.addEventListener('load', background);
        // a switch between light and dark mode
        var later = function () { setTimeout(background, 50); };
        document.addEventListener('load', function (e) { if (e.target && e.target.tagName === 'LINK') { later(); } }, true);
        new MutationObserver(later).observe(document.head, { childList: true, subtree: true, attributes: true, attributeFilter: ['href', 'media', 'disabled'] });
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', later);
    })();

    // ---- Collections of a person, loaded when the row is opened ----
    function closePerson(b) {
        b.setAttribute('aria-expanded', 'false');
        all('#rm-people tr[data-of="' + b.getAttribute('data-person') + '"]').forEach(function (tr) { tr.hidden = true; });
    }
    all('#rm-people .rm-toggle').forEach(function (b) {
        var node = b.getAttribute('data-person');
        var state = ''; // '', loading, done
        b.addEventListener('click', function () {
            if (b.getAttribute('aria-expanded') === 'true') { closePerson(b); return; }
            b.setAttribute('aria-expanded', 'true');
            all('#rm-people tr[data-of="' + node + '"]').forEach(function (tr) { tr.hidden = false; });
            if (state) { return; }
            state = 'loading';
            var row = b.closest('tr');
            var wait = document.createElement('tr');
            wait.setAttribute('data-of', node);
            wait.innerHTML = '<td class="rm-check"></td><td colspan="5">Loading...</td>';
            row.after(wait);
            ask('rows', { people: node })
                .then(function (d) {
                    wait.remove();
                    row.insertAdjacentHTML('afterend', d.html);
                    state = 'done';
                    if (b.getAttribute('aria-expanded') !== 'true') { closePerson(b); }
                })
                .catch(function () {
                    wait.remove();
                    state = '';
                    b.setAttribute('aria-expanded', 'false');
                    alert('The collections could not be loaded. Reload the page.');
                });
        });
    });
    if ($('rm-people-close')) {
        $('rm-people-close').addEventListener('click', function () { all('#rm-people .rm-toggle').forEach(closePerson); });
    }

    // ---- Tree of collections ----
    // A tick covers everything below it, like the rule does: the rows below are ticked and locked.
    // Ticks in closed branches and outside the search stay; the dialog lists all selected collections.
    var treeRows = all('#rm-tree tbody tr').map(function (tr) {
        return {
            tr: tr,
            ref: tr.getAttribute('data-ref'),
            path: tr.getAttribute('data-path').split(',').filter(Boolean),
            label: tr.getAttribute('data-label'),
            box: tr.querySelector('.rm-folder'),
            toggle: tr.querySelector('.rm-toggle')
        };
    });
    function folders() { return treeRows.filter(function (r) { return r.box.checked && !r.box.disabled; }); }

    (function () {
        if (!treeRows.length) { return; }
        var MAX = 500; // data.php counts at most this many
        var KEY = 'rights_manager_open';
        var search = $('rm-tree-filter');
        var allBox = $('rm-tree-all');
        var button = $('rm-assign-folders');
        var open = {};     // open branches without a search, kept while the browser tab is open
        var found = null;  // open branches during a search
        var hits = {};
        var wide = {};     // matches opened by hand during a search: show everything below
        var onlyOpen = $('rm-only-open');
        var onlyTicked = $('rm-only-ticked');
        var byRef = {};
        treeRows.forEach(function (r) { byRef[r.ref] = r; });
        try { JSON.parse(sessionStorage.getItem(KEY) || '[]').forEach(function (ref) { open[ref] = true; }); } catch (e) { open = {}; }

        function draw() {
            var shown = 0;
            var now = found || open;
            var context = {}; // parents of the collections found
            Object.keys(hits).forEach(function (ref) { byRef[ref].path.forEach(function (p) { context[p] = true; }); });
            treeRows.forEach(function (r) {
                var reachable = r.path.every(function (p) { return now[p]; });
                var wanted = !found || hits[r.ref] || context[r.ref] || r.path.some(function (p) { return wide[p]; });
                r.tr.hidden = !(reachable && wanted);
                shown += r.tr.hidden ? 0 : 1;
                if (r.toggle) { r.toggle.setAttribute('aria-expanded', now[r.ref] ? 'true' : 'false'); }
            });
            $('rm-tree-count').textContent = '(' + shown + ' of ' + treeRows.length + ' shown)';
            $('rm-tree-none').hidden = shown > 0;
            marks();
        }
        function save() {
            if (found) { return; }
            try { sessionStorage.setItem(KEY, JSON.stringify(Object.keys(open).filter(function (ref) { return open[ref]; }))); } catch (e) { /* storage is off */ }
        }
        // "Select all": the top level, or the collections found by the search
        function candidates() { return treeRows.filter(function (r) { return found ? hits[r.ref] : !r.path.length; }); }
        function marks() {
            var partly = {};
            var sel = folders();
            sel.forEach(function (r) { r.path.forEach(function (p) { partly[p] = true; }); });
            treeRows.forEach(function (r) { r.box.indeterminate = !r.box.checked && !!partly[r.ref]; });
            var c = candidates();
            allBox.checked = c.length > 0 && c.every(function (r) { return r.box.checked; });
            allBox.indeterminate = !allBox.checked && sel.length > 0;
            button.disabled = !sel.length || sel.length > MAX;
            button.textContent = sel.length > MAX ? 'Select at most ' + MAX + ' collections' : 'Assign to selected collections' + (sel.length ? ' (' + sel.length + ')' : '');
        }
        function tick(row, on) {
            if (row.box.disabled) { return; } // covered by a collection above
            row.box.checked = on;
            treeRows.forEach(function (r) {
                if (r.path.indexOf(row.ref) !== -1) { r.box.checked = on; r.box.disabled = on; }
            });
        }

        treeRows.forEach(function (r) {
            r.box.addEventListener('change', function () { tick(r, r.box.checked); marks(); });
            if (r.toggle) {
                r.toggle.addEventListener('click', function () {
                    var now = found || open;
                    now[r.ref] = !now[r.ref];
                    if (found && hits[r.ref]) { wide[r.ref] = now[r.ref]; }
                    save();
                    draw();
                });
            }
        });
        allBox.addEventListener('change', function () {
            if (allBox.checked) {
                candidates().forEach(function (r) { tick(r, true); });
            } else {
                treeRows.forEach(function (r) { r.box.checked = false; r.box.disabled = false; });
            }
            marks();
        });
        [['rm-expand', true], ['rm-collapse', false]].forEach(function (b) {
            if (!$(b[0])) { return; }
            $(b[0]).addEventListener('click', function () {
                var now = found || open;
                treeRows.forEach(function (r) { if (r.toggle) { now[r.ref] = b[1]; wide[r.ref] = b[1] && !!hits[r.ref]; } });
                save();
                draw();
            });
        });
        // Shows the matches and the folders above them, also in closed branches
        function find() {
            var q = search.value.trim().toLowerCase();
            hits = {};
            wide = {};
            found = q === '' && !onlyOpen.checked && !onlyTicked.checked ? null : {};
            if (found) {
                var ticked = {};
                folders().forEach(function (r) { ticked[r.ref] = true; });
                treeRows.forEach(function (r) {
                    var parent = r.path.length ? byRef[r.path[r.path.length - 1]].label : '';
                    var name = parent ? r.label.slice(parent.length + 3) : r.label;
                    // the name with the number, or a path such as "events / 2026" that ends here
                    var match = (name + ' ' + r.ref).toLowerCase().indexOf(q) !== -1
                        || (r.label.toLowerCase().indexOf(q) !== -1 && parent.toLowerCase().indexOf(q) === -1);
                    if (match && (!onlyOpen.checked || r.tr.hasAttribute('data-open')) && (!onlyTicked.checked || ticked[r.ref])) {
                        hits[r.ref] = true;
                        r.path.forEach(function (p) { found[p] = true; });
                    }
                });
            }
            draw();
        }
        search.addEventListener('input', find);
        search.addEventListener('keydown', function (e) { if (e.key === 'Escape') { search.value = ''; find(); } });
        onlyOpen.addEventListener('change', find);
        onlyTicked.addEventListener('change', find);
        draw();
    })();

    // ---- Select all ----
    function people() { return all('.rm-person').filter(function (c) { return c.checked; }); }
    var assignPeople = $('rm-assign-people');
    function count() {
        if (!assignPeople) { return; }
        var n = people().length;
        assignPeople.disabled = n === 0;
        assignPeople.textContent = 'Assign consent to selected people' + (n ? ' (' + n + ')' : '');
    }
    all('.rm-all').forEach(function (box) {
        box.addEventListener('change', function () {
            all('.rm-person, .rm-card input[type=checkbox], .rm-list tbody input[type=checkbox]').forEach(function (c) {
                var tr = c.closest('tr');
                if (!tr || !tr.hidden) { c.checked = box.checked; }
            });
            count();
        });
    });
    page.addEventListener('change', count);
    count();

    // ---- Withdraw dialog ----
    var withdraw = $('rm-withdraw');
    if (withdraw) {
        var wform = withdraw.querySelector('form');
        all('.rm-withdraw').forEach(function (b) {
            b.addEventListener('click', function () {
                wform.elements.kind.value = b.getAttribute('data-kind');
                wform.elements.targets.value = b.getAttribute('data-ref');
                $('rm-withdraw-name').textContent = b.getAttribute('data-name');
                withdraw.showModal();
            });
        });
        $('rm-withdraw-cancel').addEventListener('click', function () { withdraw.close(); });
    }

    // ---- Names of similar faces ----
    all('.rm-use-name').forEach(function (b) {
        b.addEventListener('click', function () { page.querySelector('input[name=name]').value = b.getAttribute('data-name'); });
    });

    // ---- Metadata of a person, in steps ----
    var meta = $('rm-meta');
    if (meta) {
        var running = false;
        window.addEventListener('beforeunload', function (e) { if (running) { e.preventDefault(); e.returnValue = ''; } });
        meta.addEventListener('submit', function (e) {
            e.preventDefault();
            if (running) { return; }
            var el = meta.elements;
            var count = el.scope.selectedOptions[0].getAttribute('data-count');
            var field = el.field.selectedOptions[0].textContent.trim();
            var replace = el.mode.value === 'replace';
            if (!confirm((replace ? 'Replace the field ' + field + ' with "' : 'Add to the field ' + field + ': "') + el.value.value.trim() + '" in ' + count + ' resource(s)?'
                + (replace ? '\n\nThe old values are lost, also those of other people in the same pictures.' : ''))) { return; }
            var data = new FormData($('rm-token'));
            new FormData(meta).forEach(function (v, k) { data.append(k, v); });
            data.append('what', 'metadata');
            var sum = { changed: 0, same: 0, skipped: 0 };
            var text = $('rm-meta-text');
            var button = meta.querySelector('button[type=submit]');
            var stop = function (message) { running = false; button.disabled = false; text.textContent = message; };
            var result = function () {
                return sum.changed + ' changed, ' + sum.same + ' already had the value'
                    + (sum.skipped ? ', ' + sum.skipped + ' skipped (no edit access, locked, the field does not belong to the resource type, or it already has its only value)' : '') + '.';
            };
            var step = function (after) {
                data.set('after', after);
                fetch(url, { method: 'POST', credentials: 'same-origin', body: data })
                    .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
                    .then(function (d) {
                        if (d.error) { stop(d.error); return; }
                        Object.keys(sum).forEach(function (k) { sum[k] += d[k]; });
                        if (d.left > 0) {
                            text.textContent = d.left + ' resource(s) left. Keep this page open. ' + result();
                            step(d.after);
                        } else {
                            stop('Done: ' + result());
                        }
                    })
                    .catch(function () { stop('The update stopped: ' + result() + ' Start it again to continue - resources that already have the value are left as they are.'); });
            };
            running = true;
            touched = true; // open work must not reload the page
            button.disabled = true;
            text.hidden = false;
            text.textContent = 'Working...';
            step(0);
        });
    }

    // ---- File names: placeholders and example ----
    var names = $('rm-names');
    if (names) {
        var template = $('rm-template');
        var timer = 0;
        var asked = 0;
        var example = function () {
            var q = new URLSearchParams();
            new FormData(names).forEach(function (v, k) { if (k.indexOf('name_') === 0 || k === 'resource') { q.append(k, v); } });
            q.append('what', 'name');
            var id = ++asked;
            fetch(url + '?' + q, { credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
                .catch(function () { return { error: 'The example could not be loaded.' }; })
                .then(function (d) {
                    if (id !== asked) { return; }
                    $('rm-name-before').textContent = d.before || '';
                    $('rm-name-after').textContent = d.error || d.after;
                    $('rm-name-external').textContent = d.external || '';
                    all('[data-value]', names).forEach(function (td) { td.textContent = (d.values || {})[td.getAttribute('data-value')] || '-'; });
                });
        };
        names.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(example, 300); });
        all('.rm-insert', names).forEach(function (b) {
            b.addEventListener('click', function () {
                template.setRangeText(b.getAttribute('data-text'), template.selectionStart, template.selectionEnd, 'end');
                template.focus();
                touched = true;
                example();
            });
        });
        example();
    }

    // ---- Assign dialog ----
    // Collections: the collections are fixed, the tab "Consent for selected people" offers the people in them.
    // People and Faces: the people are fixed, "Only in these collections" offers their collections.
    if (!dialog) { return; }
    var form = dialog.querySelector('form');
    var el = form.elements;
    var inTree = !el.where;            // page Collections
    var picked = inTree ? el.people : el.folders;
    var fixed = inTree ? el.folders : el.people;
    var pick = $('rm-pick');           // missing when the Faces plugin is off
    var pickAll = $('rm-pick-all');
    var note = $('rm-pick-note');
    var LIMIT = 500;                   // data.php takes at most this many
    var request = 0;
    var loading = 0;
    var loaded = null;                 // the list belongs to these collections or people

    function kind() {
        var c = form.querySelector('input[name=kind]:checked') || form.querySelector('input[name=kind]');
        return c.value;
    }
    function record() { return form.querySelector('[data-kind="' + kind() + '"] select'); }
    function picks() { return pick ? all('input', pick) : []; }
    function needsList() { return inTree ? kind() === 'person' : el.where.value === 'folders'; }
    function size(field) { return field.value ? field.value.split(',').length : 0; }

    // Collections: a tick covers everything below it
    function cover(box) {
        picks().forEach(function (c) {
            if (c.getAttribute('data-path').split(',').indexOf(box.value) !== -1) { c.checked = box.checked; c.disabled = box.checked; }
        });
    }
    function collect() {
        picked.value = picks().filter(function (c) { return c.checked && !c.disabled; }).map(function (c) { return c.value; }).join(',');
    }
    function searchPeople() {
        var q = $('rm-pick-search').value.trim().toLowerCase();
        // ticked people stay visible: they are part of the assignment
        all('label', pick).forEach(function (l) { l.hidden = l.getAttribute('data-name').indexOf(q) === -1 && !l.querySelector('input').checked; });
    }

    // Loads the list to choose from and ticks the numbers in $ticks
    function load(ticks) {
        var id = ++loading;
        var key = fixed.value;
        loaded = key;
        picked.value = '';
        pick.textContent = 'Loading...';
        refresh();
        ask(inTree ? 'people' : 'folders', inTree ? { folders: key } : { people: key, all: pickAll.checked ? '1' : '' })
            .then(function (d) {
                if (id !== loading) { return; }
                pick.innerHTML = d.html;
                picks().forEach(function (c) {
                    if (ticks.indexOf(c.value) === -1 || c.disabled) { return; }
                    c.checked = true;
                    if (!inTree) { cover(c); }
                });
                if (inTree) {
                    note.textContent = d.count ? '' : 'Nobody was recognised in this collection yet. ';
                    if (d.unknown) {
                        var a = document.createElement('a');
                        a.href = d.url;
                        a.textContent = d.unknown + ' unknown face(s)';
                        note.append(a, ' - give them a name first.');
                    }
                    searchPeople();
                } else if (!d.html) {
                    pick.textContent = 'These people are in no featured collection.';
                }
                collect();
                refresh();
            })
            .catch(function () {
                if (id !== loading) { return; }
                loaded = null;
                pick.textContent = 'The list could not be loaded. Close this window and reload the page.';
            });
    }

    function refresh() {
        var k = kind();
        all('[data-kind]', form).forEach(function (part) {
            part.hidden = part.getAttribute('data-kind') !== k;
            all('select[name], input[name]', part).forEach(function (i) { i.disabled = part.hidden; });
        });
        if (!inTree) { $('rm-where').hidden = !needsList(); }
        var isNew = record().value === '0';
        $('rm-new').hidden = !isNew;
        if ($('rm-name')) {
            $('rm-name').hidden = k === 'person'; // named after the person
            $('rm-name-label').textContent = k === 'license' ? 'Licence holder' : 'Name, e.g. the event';
            el.name.required = isNew && k !== 'person';
        }
        var single = k !== 'person' || size(el.people) < 2;
        $('rm-doc').hidden = !single;
        el.document.disabled = !single || !isNew;

        var id = ++request;
        var missing = needsList() && !picked.value;
        $('rm-submit').disabled = true;
        $('rm-submit').textContent = 'Assign';
        if (missing || size(el.people) > LIMIT || size(el.folders) > LIMIT) {
            $('rm-preview').textContent = missing ? 'Select at least one ' + (inTree ? 'person.' : 'collection.') : 'Select at most ' + LIMIT + '.';
            return;
        }
        $('rm-preview').textContent = 'Counting...';
        ask('preview', { kind: k, people: el.people.value, folders: el.folders.value, where: inTree ? '' : el.where.value, record: record().value })
            .then(function (d) {
                if (id !== request) { return; }
                var t = d.total + ' resource(s)';
                if (d.linked) { t += ', ' + d.linked + ' already have this record'; }
                if (d.faces) { t += '. Covers ' + d.faces + ' detected face(s), ' + d.unknown + ' of them unknown - every person must have agreed'; }
                if (d.closer) { t += '. ' + d.closer + ' more keep another consent that was assigned to a collection further down'; }
                $('rm-preview').textContent = t + '.';
                $('rm-submit').textContent = 'Assign to ' + d.total + ' resource(s)';
                $('rm-submit').disabled = false;
            })
            .catch(function () {
                if (id === request) { $('rm-preview').textContent = 'The preview could not be loaded. Close this window and reload the page.'; }
            });
    }
    // after a change of the tab or of "Where"
    function change() {
        if (!needsList()) { picked.value = ''; } else if (loaded !== fixed.value) { load([]); return; } else { collect(); }
        refresh();
    }

    function open(b) {
        var sel;
        var ticks = [];
        var text = '';
        if (inTree) {
            sel = b.hasAttribute('data-folders') ? [{ ref: b.getAttribute('data-folders'), label: b.getAttribute('data-label') }] : folders();
            if (b.hasAttribute('data-tab')) { form.querySelector('input[name=kind][value="' + b.getAttribute('data-tab') + '"]').checked = true; }
            if (pick) { $('rm-pick-search').value = ''; pickAll.checked = false; }
        } else {
            sel = b.hasAttribute('data-people') ? [{ ref: b.getAttribute('data-people'), label: b.getAttribute('data-label') }]
                : people().map(function (c) { return { ref: c.value, label: c.getAttribute('data-name') }; });
            var where = b.hasAttribute('data-folders') ? 'folders' : 'all';
            if (b.hasAttribute('data-folders')) { ticks = b.getAttribute('data-folders').split(','); }
            if (b.hasAttribute('data-faces')) {
                var faces = all('.rm-card input[name="faces[]"]').filter(function (c) { return c.checked; });
                if (!faces.length) { alert('Select at least one face.'); return; }
                var outside = 0;
                faces.forEach(function (c) {
                    var f = c.getAttribute('data-folders').split(',').filter(Boolean);
                    outside += f.length ? 0 : 1;
                    ticks = ticks.concat(f);
                });
                where = 'folders';
                text = 'Ticked: the collections of the ' + faces.length + ' selected face(s). Other pictures of the person in these collections are covered too.'
                    + (outside ? ' ' + outside + ' selected face(s) are in no featured collection: only "All resources with the person" covers them.' : '');
            }
            el.where.value = where;
            pickAll.checked = false;
            note.textContent = text;
        }
        var labels = sel.map(function (t) { return t.label; });
        var list = inTree && sel.length > 1;
        fixed.value = sel.map(function (t) { return t.ref; }).join(',');
        picked.value = '';
        loaded = null;
        $('rm-target').textContent = list ? sel.length + ' collections' : (sel.length > 3 ? sel.length + ' people' : labels.join(', '));
        $('rm-targets').hidden = !list;
        $('rm-targets').textContent = '';
        (list ? labels : []).forEach(function (l) { $('rm-targets').appendChild(document.createElement('li')).textContent = l; });
        if (needsList()) { load(ticks); } else { refresh(); }
        dialog.showModal();
    }

    // also for buttons in rows that were loaded later
    page.addEventListener('click', function (e) {
        var b = e.target.closest('.rm-assign');
        if (b && !b.disabled) { open(b); }
    });
    all('input[name=kind], input[name=where]', form).forEach(function (i) { i.addEventListener('change', change); });
    all('select[name=record]', form).forEach(function (i) { i.addEventListener('change', refresh); });
    if (pick) {
        pick.addEventListener('change', function (e) {
            if (!inTree) { cover(e.target); }
            collect();
            refresh();
        });
        pickAll.addEventListener('change', function () {
            if (!inTree) { load(picked.value.split(',')); return; }
            all('label', pick).forEach(function (l) { if (!l.hidden) { l.querySelector('input').checked = pickAll.checked; } });
            searchPeople();
            collect();
            refresh();
        });
    }
    if ($('rm-pick-search')) {
        $('rm-pick-search').addEventListener('input', function () { pickAll.checked = false; searchPeople(); });
        $('rm-pick-search').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } }); // would send the form
    }
    $('rm-cancel').addEventListener('click', function () { dialog.close(); });

    // after "Save name" with "then assign a consent"; only once, not again when the page is reloaded
    var auto = page.querySelector('.rm-assign[data-auto]');
    if (auto) {
        var here = new URL(window.location.href);
        here.searchParams.delete('assign');
        history.replaceState(history.state, '', here.href);
        open(auto);
    }
})();
