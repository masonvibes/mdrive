/* mdrive — no framework, no build step. Progressive: every page works without
 * this file except the uploader, which can't exist without it. */

(function () {
    'use strict';

    var CFG = window.MDRIVE || {};

    // ---- helpers ---------------------------------------------------------

    function post(url, data) {
        var body = new FormData();
        Object.keys(data).forEach(function (k) { body.append(k, data[k]); });
        return fetch(url, { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (r) {
                return r.json().catch(function () { return { error: 'Server error.' }; })
                    .then(function (j) { return { ok: r.ok, status: r.status, data: j }; });
            });
    }

    function copy(text, btn) {
        var done = function () {
            if (!btn) { return; }
            var was = btn.innerHTML;
            btn.textContent = 'Copied';
            setTimeout(function () { btn.innerHTML = was; }, 1400);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done, function () { fallback(text, done); });
        } else {
            fallback(text, done);
        }
    }

    // Clipboard API needs HTTPS. A drive on plain http still has to be able to
    // copy the key, and the key is only on screen once.
    function fallback(text, done) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.left = '-9999px';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); done(); } catch (e) { /* user copies by hand */ }
        document.body.removeChild(ta);
    }

    function fmt(bytes) {
        if (bytes < 1024) { return bytes + ' B'; }
        var u = ['KB', 'MB', 'GB', 'TB'], n = bytes, i = -1;
        do { n /= 1024; i++; } while (n >= 1024 && i < u.length - 1);
        return (n >= 10 ? Math.round(n) : Math.round(n * 10) / 10) + ' ' + u[i];
    }

    // ---- copy / swatches / confirm ---------------------------------------

    document.addEventListener('click', function (e) {
        var el = e.target.closest('[data-copy], [data-copy-text], [data-swatch], [data-confirm], [data-regen], [data-delete], [data-delete-file]');
        if (!el) { return; }

        if (el.hasAttribute('data-copy')) {
            var src = document.querySelector(el.getAttribute('data-copy'));
            if (src) { copy(src.textContent.trim(), el); }
            return;
        }

        if (el.hasAttribute('data-copy-text')) {
            copy(el.getAttribute('data-copy-text'), el);
            return;
        }

        if (el.hasAttribute('data-swatch')) {
            var hex = el.getAttribute('data-swatch');
            var input = document.getElementById('accent');
            if (input) { input.value = hex; }
            document.querySelectorAll('.swatch').forEach(function (s) { s.classList.remove('is-on'); });
            el.classList.add('is-on');
            document.documentElement.style.setProperty('--accent', hex);
            return;
        }

        if (el.hasAttribute('data-confirm')) {
            if (!window.confirm(el.getAttribute('data-confirm'))) { e.preventDefault(); }
            return;
        }

        if (el.hasAttribute('data-regen')) {
            var rname = el.getAttribute('data-name') || 'this share';
            if (!window.confirm('New key for "' + rname + '"?\n\nThe current key stops working immediately, and the new one is shown once on the next screen.')) { return; }
            post(CFG.apiUrl, { action: 'regenerate_key', id: el.getAttribute('data-regen'), csrf: CFG.csrf })
                .then(function (r) {
                    if (!r.ok) { window.alert(r.data.error || 'Could not make a new key.'); return; }
                    // Server stashed the key for one render; the share page shows
                    // it in the proper reveal block (copy key, copy link, email).
                    window.location.href = r.data.redirect;
                });
            return;
        }

        if (el.hasAttribute('data-delete')) {
            var dname = el.getAttribute('data-name') || 'this share';
            if (!window.confirm('Delete "' + dname + '"?\n\nIts files and its key go with it. There is no undo.')) { return; }
            post(CFG.apiUrl, { action: 'delete_share', id: el.getAttribute('data-delete'), csrf: CFG.csrf })
                .then(function (r) {
                    if (!r.ok) { window.alert(r.data.error || 'Could not delete.'); return; }
                    window.location.href = CFG.adminUrl;
                });
            return;
        }

        if (el.hasAttribute('data-delete-file')) {
            var fname = el.getAttribute('data-name') || 'this file';
            if (!window.confirm('Delete "' + fname + '"?')) { return; }
            post(CFG.apiUrl, { action: 'delete_file', id: el.getAttribute('data-delete-file'), csrf: CFG.csrf })
                .then(function (r) {
                    if (!r.ok) { window.alert(r.data.error || 'Could not delete.'); return; }
                    var row = el.closest('.list-row');
                    if (row) { row.remove(); }
                });
        }
    });

    // ---- uploader --------------------------------------------------------

    var drop = document.getElementById('drop');
    if (!drop || !CFG.shareId) { return; }

    var picker  = document.getElementById('picker');
    var uploads = document.getElementById('uploads');
    var CHUNK   = 4 * 1024 * 1024; // comfortably under any sane post_max_size

    drop.addEventListener('click', function () { picker.click(); });
    drop.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); picker.click(); }
    });
    picker.addEventListener('change', function () { queue(picker.files); picker.value = ''; });

    ['dragenter', 'dragover'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-over'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('is-over'); });
    });
    drop.addEventListener('drop', function (e) {
        if (e.dataTransfer && e.dataTransfer.files) { queue(e.dataTransfer.files); }
    });

    function row(file) {
        uploads.hidden = false;
        var el = document.createElement('div');
        el.className = 'up-row';
        el.innerHTML =
            '<div class="up-head"><span class="up-name"></span><span class="up-stat">waiting</span></div>' +
            '<div class="up-bar"><div class="up-fill"></div></div>';
        el.querySelector('.up-name').textContent = file.name;
        uploads.appendChild(el);
        return {
            stat: el.querySelector('.up-stat'),
            fill: el.querySelector('.up-fill'),
            set: function (pct, text) {
                this.fill.style.width = pct + '%';
                this.stat.textContent = text;
            },
            fail: function (text) {
                this.stat.textContent = text;
                this.stat.classList.add('is-error');
            },
            done: function () {
                this.fill.style.width = '100%';
                this.fill.classList.add('is-done');
                this.stat.textContent = 'done';
            }
        };
    }

    // One file at a time, in order. Saturating a home upstream with parallel
    // chunks makes every file slower and the progress bar a liar.
    function queue(files) {
        var list = Array.prototype.slice.call(files);
        (function next() {
            if (!list.length) { return; }
            send(list.shift()).then(next, next);
        })();
    }

    function send(file) {
        var ui = row(file);

        if (file.size > CFG.maxSize) {
            ui.fail('too big — max ' + fmt(CFG.maxSize));
            return Promise.reject();
        }
        if (file.size === 0) {
            ui.fail('empty file');
            return Promise.reject();
        }

        return post(CFG.uploadUrl, {
            action: 'begin', share_id: CFG.shareId, csrf: CFG.csrf,
            name: file.name, size: file.size
        }).then(function (r) {
            if (!r.ok) { ui.fail(r.data.error || 'failed'); throw new Error('begin');
            }
            return pump(file, r.data.upload_id, ui);
        });
    }

    function pump(file, uploadId, ui) {
        var offset = 0;
        var tries  = 0;

        function step() {
            var end   = Math.min(offset + CHUNK, file.size);
            var last  = end >= file.size;
            var slice = file.slice(offset, end);

            var body = new FormData();
            body.append('action', 'chunk');
            body.append('share_id', CFG.shareId);
            body.append('csrf', CFG.csrf);
            body.append('upload_id', uploadId);
            body.append('offset', offset);
            body.append('name', file.name);
            if (last) { body.append('last', '1'); }
            body.append('chunk', slice);

            return fetch(CFG.uploadUrl, { method: 'POST', body: body, credentials: 'same-origin' })
                .then(function (r) {
                    return r.json().catch(function () { return {}; })
                        .then(function (j) { return { ok: r.ok, status: r.status, data: j }; });
                })
                .then(function (r) {
                    // The server tracks the real offset. If we disagree — a
                    // retry landed twice, a chunk half-arrived — believe it and
                    // resume from where it actually is rather than corrupting
                    // the file.
                    if (r.status === 409 && typeof r.data.expected_offset === 'number') {
                        offset = r.data.expected_offset;
                        return step();
                    }
                    if (!r.ok) {
                        throw new Error(r.data.error || 'upload failed');
                    }

                    offset = end;
                    ui.set(Math.round((offset / file.size) * 100),
                           fmt(offset) + ' / ' + fmt(file.size));
                    tries = 0;

                    if (last) {
                        ui.done();
                        addFileRow(r.data.file);
                        return;
                    }
                    return step();
                })
                .catch(function (err) {
                    // A blip on a 1GB upload costs one chunk, not the file.
                    if (tries < 3) {
                        tries++;
                        ui.set(Math.round((offset / file.size) * 100), 'retrying ' + tries + '/3');
                        return new Promise(function (res) { setTimeout(res, 1200 * tries); }).then(step);
                    }
                    ui.fail(err.message || 'failed');
                    throw err;
                });
        }

        return step();
    }

    function addFileRow(file) {
        if (!file) { return; }
        var list = document.getElementById('filelist');
        if (!list) { return; }
        var empty = list.querySelector('.list-empty');
        if (empty) { empty.remove(); }

        var el = document.createElement('div');
        el.className = 'list-row file-row';
        el.innerHTML =
            '<div class="file-main">' +
              '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" ' +
                   'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
                '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/>' +
              '</svg>' +
              '<div style="min-width:0;"><div class="file-name"></div><div class="file-size"></div></div>' +
            '</div>' +
            '<div class="share-actions">' +
              '<button type="button" class="danger" data-delete-file="" title="Delete">' +
                '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" ' +
                     'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
                  '<path d="M4 7h16"/><path d="M10 11v6M14 11v6"/><path d="M6 7l1 13h10l1-13"/><path d="M9 7V4h6v3"/>' +
                '</svg>' +
              '</button>' +
            '</div>';
        el.querySelector('.file-name').textContent = file.name;
        el.querySelector('.file-size').textContent = file.size;
        var del = el.querySelector('[data-delete-file]');
        del.setAttribute('data-delete-file', file.id);
        del.setAttribute('data-name', file.name);
        list.appendChild(el);
    }
})();
