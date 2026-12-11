/*
 * Catlyn Cloud Storage – setup screens (no build step, no dependencies).
 */
(function () {
    'use strict';

    var cfg = JSON.parse(document.getElementById('ccs-config').textContent);
    var main = document.getElementById('ccs-main');
    var statusEl = document.getElementById('ccs-status');
    var ownScript = document.querySelector('script[src*="cloud-storage.js"]');
    var LOGO_BASE = new URL('../vendor/svg-logos/', ownScript ? ownScript.src : location.href).href;
    var toastsEl = document.getElementById('ccs-toasts');

    var SECRET_FIELDS = {
        s3: ['secretAccessKey'],
        azure: ['accountKey', 'connectionString', 'sasToken', 'clientSecret'],
        gcs: ['serviceAccountJson']
    };
    var ACTIVE_RUN = ['queued', 'running', 'stopping'];
    var STEPS = [
        { key: 'provider', label: 'Provider', hint: 'Where files will live' },
        { key: 'connection', label: 'Connection', hint: 'Bucket and credentials' },
        { key: 'files', label: 'Files & delivery', hint: 'What moves, how it is served' },
        { key: 'test', label: 'Test', hint: 'Write, read and delete a probe' },
        { key: 'review', label: 'Review', hint: 'Save and switch on' }
    ];
    var S3_REGIONS = ['us-east-1', 'us-east-2', 'us-west-1', 'us-west-2', 'ca-central-1', 'eu-west-1', 'eu-west-2', 'eu-west-3',
        'eu-central-1', 'eu-central-2', 'eu-north-1', 'eu-south-1', 'ap-south-1', 'ap-south-2', 'ap-southeast-1', 'ap-southeast-2',
        'ap-northeast-1', 'ap-northeast-2', 'ap-east-1', 'me-central-1', 'sa-east-1', 'af-south-1'];

    var S = {
        data: null,
        form: null,
        view: 'overview',
        step: 0,
        errors: {},
        formError: null,
        test: null,
        testedKey: null,
        testing: false,
        busy: null,
        health: null,
        healthBusy: false,
        secretEdit: {},
        openDetails: {},
        migrate: { storage: '', direction: 'to-cloud', dryRun: false },
        log: null,
        pollTimer: null
    };

    /* ---------- helpers ---------- */

    function h(tag, attrs) {
        var el = document.createElement(tag);
        attrs = attrs || {};
        Object.keys(attrs).forEach(function (k) {
            var v = attrs[k];
            if (v === null || v === undefined || v === false) {
                return;
            }
            if (k === 'class') {
                el.className = v;
            } else if (k.indexOf('on') === 0) {
                el.addEventListener(k.slice(2), v);
            } else if (k === 'value' || k === 'checked') {
                el[k] = v;
            } else if (v === true) {
                el.setAttribute(k, '');
            } else {
                el.setAttribute(k, String(v));
            }
        });
        for (var i = 2; i < arguments.length; i++) {
            append(el, arguments[i]);
        }
        return el;
    }

    function append(el, kid) {
        if (kid === null || kid === undefined || kid === false) {
            return;
        }
        if (Array.isArray(kid)) {
            kid.forEach(function (k) { append(el, k); });
        } else if (kid instanceof Node) {
            el.appendChild(kid);
        } else {
            el.appendChild(document.createTextNode(String(kid)));
        }
    }

    function clone(v) {
        return JSON.parse(JSON.stringify(v));
    }

    function getPath(obj, path) {
        return path.split('.').reduce(function (o, k) { return o == null ? undefined : o[k]; }, obj);
    }

    function setPath(obj, path, value) {
        var parts = path.split('.');
        var last = parts.pop();
        var target = parts.reduce(function (o, k) { o[k] = o[k] || {}; return o[k]; }, obj);
        target[last] = value;
    }

    function fieldId(path) {
        return 'f-' + path.replace(/\./g, '-');
    }

    function provider() {
        return S.form ? S.form.provider : 's3';
    }

    function providerInfo(value) {
        return (S.data.providers || []).find(function (p) { return p.value === value; }) || { label: value };
    }

    function isConfigured() {
        return !!(S.data && S.data.settings.bucket);
    }

    function containerWord(p) {
        return (p || provider()) === 'azure' ? 'container' : 'bucket';
    }

    function bytes(n) {
        if (!n) {
            return '0 B';
        }
        var units = ['B', 'KB', 'MB', 'GB', 'TB'];
        var i = Math.min(units.length - 1, Math.floor(Math.log(n) / Math.log(1024)));
        return (n / Math.pow(1024, i)).toFixed(i ? 1 : 0) + ' ' + units[i];
    }

    function num(n) {
        return n === null || n === undefined ? '–' : Number(n).toLocaleString();
    }

    function when(value) {
        if (!value) {
            return '–';
        }
        var d = new Date(String(value).replace(' ', 'T'));
        if (isNaN(d.getTime())) {
            return String(value);
        }
        return d.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
    }

    function storageLabel(value) {
        var s = (S.data.storages || []).find(function (x) { return x.value === value; });
        return s ? s.label : value;
    }

    function deliveryLabel(mode) {
        return {
            app: 'Through Catlyn',
            public: 'Public bucket URLs',
            cdn: 'CDN',
            signed: 'Signed, expiring links'
        }[mode] || mode;
    }

    /* ---------- API ---------- */

    function api(method, path, body) {
        var headers = { Accept: 'application/json' };
        if (method !== 'GET') {
            headers['Content-Type'] = 'application/json';
            headers['X-Catlyn-Csrf'] = cfg.csrf;
            if (cfg.adminCsrf) {
                headers['X-catlyn-csrf-token'] = cfg.adminCsrf;
            }
        }
        return fetch(cfg.api + path, {
            method: method,
            headers: headers,
            credentials: 'same-origin',
            body: body === undefined ? undefined : JSON.stringify(body)
        }).then(function (res) {
            return res.json().catch(function () { return null; }).then(function (json) {
                if (json === null) {
                    throw { status: res.status, message: 'Your session may have ended. Reload the page and sign in again.' };
                }
                if (!res.ok) {
                    json.status = res.status;
                    json.message = json.message || 'The request failed (' + res.status + ').';
                    throw json;
                }
                return json;
            });
        }, function () {
            throw { status: 0, message: 'Could not reach the server. Check your connection and try again.' };
        });
    }

    /* ---------- feedback ---------- */

    function toast(message, kind) {
        var el = h('div', { class: 'ccs-toast' + (kind ? ' ccs-toast--' + kind : '') }, icon(kind === 'error' ? 'triangle-alert' : 'check'), h('span', null, message));
        toastsEl.appendChild(el);
        setTimeout(function () { el.remove(); }, kind === 'error' ? 8000 : 4000);
    }

    function confirmDialog(opts) {
        var dialog = document.getElementById('ccs-confirm');
        document.getElementById('ccs-confirm-title').textContent = opts.title;
        var body = document.getElementById('ccs-confirm-body');
        body.textContent = '';
        (opts.body || []).forEach(function (p) { body.appendChild(h('p', null, p)); });
        var ok = document.getElementById('ccs-confirm-ok');
        ok.textContent = opts.confirm || 'Confirm';
        ok.className = 'ccs-btn ' + (opts.danger ? 'ccs-btn--danger-solid' : 'ccs-btn--primary');

        return new Promise(function (resolve) {
            dialog.returnValue = '';
            dialog.addEventListener('close', function onClose() {
                dialog.removeEventListener('close', onClose);
                resolve(dialog.returnValue === 'ok');
            });
            dialog.showModal();
            (opts.danger ? dialog.querySelector('button[value="cancel"]') : ok).focus();
        });
    }

    function failure(err) {
        if (err && err.status === 422 && err.errors) {
            return err;
        }
        var msg = (err && err.message) || 'Something went wrong.';
        if (err && err.fix) {
            msg += ' ' + err.fix;
        }
        toast(msg, 'error');
        return err;
    }

    /* ---------- form state ---------- */

    function resetForm() {
        S.form = clone(S.data.settings);
        Object.keys(SECRET_FIELDS).forEach(function (p) {
            SECRET_FIELDS[p].forEach(function (f) { delete S.form[p][f]; });
        });
        S.secretEdit = {};
        S.errors = {};
        S.formError = null;
        S.test = null;
        S.testedKey = null;
    }

    function payload() {
        var data = clone(S.form);
        delete data.enabled;
        return data;
    }

    function formKey() {
        return JSON.stringify(payload());
    }

    function testIsCurrent() {
        return S.test && S.test.ok && S.testedKey === formKey();
    }

    function savedSecret(p, f) {
        return (S.data.settings[p] || {})[f] || { set: false };
    }

    function hasSecret(p, f) {
        var v = S.form[p][f];
        if (v && typeof v === 'object') {
            return false;
        }
        if (typeof v === 'string' && v.trim() !== '') {
            return true;
        }
        return !!savedSecret(p, f).set;
    }

    function stepOfPath(path) {
        if (path === 'provider') {
            return 0;
        }
        if (/^(storages|delivery|network|readFallback)/.test(path)) {
            return 2;
        }
        return 1;
    }

    /* ---------- client-side checks (the server validates again) ---------- */

    function clientErrors(step) {
        var e = {};
        var f = S.form;
        var p = f.provider;
        var word = containerWord(p);

        if (step === 1) {
            if (!String(f.bucket || '').trim()) {
                e.bucket = 'Enter the ' + word + ' name.';
            }
            if (p === 's3') {
                if (!f.s3.endpoint && !String(f.s3.region || '').trim()) {
                    e['s3.region'] = 'Enter the region the bucket lives in, for example eu-central-1.';
                }
                if (f.s3.authMode === 'keys') {
                    if (!String(f.s3.accessKeyId || '').trim()) {
                        e['s3.accessKeyId'] = 'Enter the access key ID.';
                    }
                    if (!hasSecret('s3', 'secretAccessKey')) {
                        e['s3.secretAccessKey'] = 'Enter the secret access key.';
                    }
                }
            } else if (p === 'azure') {
                var m = f.azure.authMode;
                if (m === 'connection_string') {
                    if (!hasSecret('azure', 'connectionString')) {
                        e['azure.connectionString'] = 'Paste the connection string from the storage account.';
                    }
                } else if (!String(f.azure.accountName || '').trim() && !f.azure.endpoint) {
                    e['azure.accountName'] = 'Enter the storage account name.';
                }
                if (m === 'shared_key' && !hasSecret('azure', 'accountKey')) {
                    e['azure.accountKey'] = 'Enter one of the account access keys.';
                }
                if (m === 'sas' && !hasSecret('azure', 'sasToken')) {
                    e['azure.sasToken'] = 'Paste the SAS token.';
                }
                if (m === 'service_principal') {
                    if (!String(f.azure.tenantId || '').trim()) {
                        e['azure.tenantId'] = 'Enter the directory (tenant) ID.';
                    }
                    if (!String(f.azure.clientId || '').trim()) {
                        e['azure.clientId'] = 'Enter the application (client) ID.';
                    }
                    if (!hasSecret('azure', 'clientSecret')) {
                        e['azure.clientSecret'] = 'Enter the client secret.';
                    }
                }
            } else if (p === 'gcs' && f.gcs.authMode === 'service_account') {
                var json = f.gcs.serviceAccountJson;
                if (!hasSecret('gcs', 'serviceAccountJson')) {
                    e['gcs.serviceAccountJson'] = 'Paste the service account key (JSON) or upload the key file.';
                } else if (typeof json === 'string' && json.trim() && json.trim().indexOf('env:') !== 0) {
                    try {
                        var parsed = JSON.parse(json);
                        if (parsed.type !== 'service_account' || !parsed.private_key || !parsed.client_email) {
                            e['gcs.serviceAccountJson'] = 'This JSON is not a service account key. Download a key of type "service_account" from Google Cloud.';
                        }
                    } catch (x) {
                        e['gcs.serviceAccountJson'] = 'This is not valid JSON. Paste the whole key file, including the curly braces.';
                    }
                }
            }
        }

        if (step === 2) {
            if (!f.storages || !f.storages.length) {
                e.storages = 'Pick at least one kind of file to keep in the cloud.';
            }
            if (f.delivery.mode === 'cdn' && !/^https:\/\/[^\s]+$/i.test(String(f.delivery.cdnBaseUrl || ''))) {
                e['delivery.cdnBaseUrl'] = 'Enter the CDN address starting with https://, for example https://cdn.example.com';
            }
            var ttl = Number(f.delivery.signedTtl);
            if (f.delivery.mode === 'signed' && (!ttl || ttl < 60 || ttl > 604800)) {
                e['delivery.signedTtl'] = 'Use a value between 60 seconds and 7 days (604800 seconds).';
            }
            if (f.delivery.mode === 'signed' && p === 'azure' && ['shared_key', 'connection_string'].indexOf(f.azure.authMode) === -1) {
                e['delivery.mode'] = 'Signed links on Azure need an account key or connection string. Pick another delivery option or change how Catlyn signs in.';
            }
        }
        return e;
    }

    /* ---------- form controls ---------- */

    function errorFor(path) {
        return S.errors[path];
    }

    function described(path, help) {
        var ids = [];
        if (help) {
            ids.push(fieldId(path) + '-help');
        }
        if (errorFor(path)) {
            ids.push(fieldId(path) + '-error');
        }
        return ids.join(' ') || null;
    }

    function fieldFooter(path, help) {
        return [
            help ? h('span', { class: 'ccs-help', id: fieldId(path) + '-help' }, help) : null,
            errorFor(path) ? h('span', { class: 'ccs-error-text', id: fieldId(path) + '-error' }, errorFor(path)) : null
        ];
    }

    function label(path, text, optional) {
        return h('label', { class: 'ccs-label', for: fieldId(path) }, text, optional ? h('span', { class: 'ccs-optional' }, ' (optional)') : null);
    }

    function onEdit(path, value) {
        setPath(S.form, path, value);
        if (S.errors[path]) {
            delete S.errors[path];
            var input = document.getElementById(fieldId(path));
            var err = document.getElementById(fieldId(path) + '-error');
            if (input) {
                input.removeAttribute('aria-invalid');
            }
            if (err) {
                err.remove();
            }
        }
    }

    function textField(o) {
        var value = getPath(S.form, o.path);
        return h('div', { class: 'ccs-field' },
            label(o.path, o.label, o.optional),
            h('input', {
                class: 'ccs-input' + (o.mono ? ' ccs-input--mono' : ''),
                id: fieldId(o.path),
                name: o.path,
                type: o.type || 'text',
                value: value === undefined || value === null ? '' : String(value),
                placeholder: o.placeholder,
                autocomplete: 'off',
                spellcheck: 'false',
                list: o.list,
                min: o.min,
                max: o.max,
                inputmode: o.inputmode,
                'aria-invalid': errorFor(o.path) ? 'true' : null,
                'aria-describedby': described(o.path, o.help),
                oninput: function (ev) {
                    onEdit(o.path, o.type === 'number' ? (ev.target.value === '' ? '' : Number(ev.target.value)) : ev.target.value);
                }
            }),
            fieldFooter(o.path, o.help)
        );
    }

    function selectField(o) {
        var value = getPath(S.form, o.path);
        return h('div', { class: 'ccs-field' },
            label(o.path, o.label),
            h('select', {
                class: 'ccs-select',
                id: fieldId(o.path),
                name: o.path,
                'aria-invalid': errorFor(o.path) ? 'true' : null,
                'aria-describedby': described(o.path, o.help),
                onchange: function (ev) {
                    onEdit(o.path, ev.target.value);
                    render();
                }
            }, o.options.map(function (opt) {
                return h('option', { value: opt[0], selected: String(value) === opt[0] }, opt[1]);
            })),
            fieldFooter(o.path, o.help)
        );
    }

    function checkField(o) {
        return h('div', { class: 'ccs-field' },
            h('label', { class: 'ccs-check' },
                h('input', {
                    type: 'checkbox',
                    id: fieldId(o.path),
                    checked: !!getPath(S.form, o.path),
                    'aria-describedby': o.desc ? fieldId(o.path) + '-desc' : null,
                    onchange: function (ev) {
                        onEdit(o.path, ev.target.checked);
                        if (o.rerender) {
                            render();
                        }
                    }
                }),
                h('span', { class: 'ccs-check__text' },
                    h('strong', null, o.label),
                    o.desc ? h('span', { class: 'ccs-help', id: fieldId(o.path) + '-desc' }, o.desc) : null
                )
            )
        );
    }

    function choiceField(o) {
        var value = getPath(S.form, o.path);
        return h('fieldset', { class: 'ccs-fieldset', 'aria-describedby': errorFor(o.path) ? fieldId(o.path) + '-error' : null },
            h('legend', null, o.legend),
            h('div', { class: 'ccs-choices' + (o.columns === 2 ? ' ccs-choices--2' : '') }, o.options.map(function (opt) {
                var id = fieldId(o.path) + '-' + opt.value;
                return h('label', { class: 'ccs-choice', for: id },
                    h('input', {
                        type: 'radio',
                        id: id,
                        name: o.path,
                        value: opt.value,
                        checked: value === opt.value,
                        disabled: opt.disabled,
                        onchange: function () {
                            onEdit(o.path, opt.value);
                            if (o.onchange) {
                                o.onchange(opt.value);
                            }
                            render();
                        }
                    }),
                    h('span', { class: 'ccs-choice__box' },
                        opt.logo || null,
                        h('span', null,
                            h('span', { class: 'ccs-choice__title' }, opt.title),
                            opt.desc ? h('span', { class: 'ccs-choice__desc' }, opt.desc) : null,
                            opt.tag ? h('span', { class: 'ccs-choice__tag' }, opt.tag) : null
                        )
                    )
                );
            })),
            fieldFooter(o.path, null)
        );
    }

    function secretField(o) {
        var p = o.provider;
        var f = o.field;
        var path = p + '.' + f;
        var saved = savedSecret(p, f);
        var current = S.form[p][f];
        var editing = S.secretEdit[path];
        var help = o.help ? o.help + ' ' : '';
        help += 'Stored encrypted. You can also enter env:VARIABLE_NAME to read it from an environment variable.';

        if (current && typeof current === 'object' && current.clear) {
            return h('div', { class: 'ccs-field' },
                h('span', { class: 'ccs-label' }, o.label),
                h('div', { class: 'ccs-secret' },
                    h('span', null, 'Will be removed when you save.'),
                    h('span', { class: 'ccs-spacer' }),
                    h('button', { type: 'button', class: 'ccs-btn ccs-btn--sm', onclick: function () { delete S.form[p][f]; render(); } }, 'Undo')
                ),
                fieldFooter(path, null)
            );
        }

        if (saved.set && current === undefined && !editing) {
            var source = saved.source === 'env' ? 'Read from an environment variable' : 'Saved, encrypted';
            return h('div', { class: 'ccs-field' },
                h('span', { class: 'ccs-label', id: fieldId(path) + '-label' }, o.label),
                h('div', { class: 'ccs-secret', role: 'group', 'aria-labelledby': fieldId(path) + '-label' },
                    h('span', { class: 'ccs-pill ccs-pill--' + (saved.broken ? 'error' : 'on') }, saved.broken ? 'Cannot be read' : source),
                    saved.hint ? h('span', { class: 'ccs-secret__value' }, saved.hint) : null,
                    h('span', { class: 'ccs-spacer' }),
                    h('span', { class: 'ccs-secret__actions' },
                        h('button', {
                            type: 'button', class: 'ccs-btn ccs-btn--sm', id: fieldId(path),
                            onclick: function () { S.secretEdit[path] = true; render(); focusLater(fieldId(path)); }
                        }, 'Replace'),
                        h('button', {
                            type: 'button', class: 'ccs-btn ccs-btn--sm ccs-btn--ghost',
                            onclick: function () { S.form[p][f] = { clear: true }; render(); }
                        }, 'Remove'))
                ),
                saved.broken ? h('span', { class: 'ccs-error-text' }, 'The saved value cannot be decrypted, usually because the encryption key changed. Enter it again.') : null,
                fieldFooter(path, null)
            );
        }

        var attrs = {
            class: o.textarea ? 'ccs-textarea' : 'ccs-input ccs-input--mono',
            id: fieldId(path),
            name: path,
            autocomplete: 'new-password',
            spellcheck: 'false',
            placeholder: o.placeholder,
            'aria-invalid': errorFor(path) ? 'true' : null,
            'aria-describedby': described(path, help),
            oninput: function (ev) { onEdit(path, ev.target.value); }
        };
        attrs.value = typeof current === 'string' ? current : '';
        var input = o.textarea ? h('textarea', attrs) : h('input', Object.assign(attrs, { type: 'password' }));

        return h('div', { class: 'ccs-field' },
            label(path, o.label),
            input,
            h('div', { class: 'ccs-row', style: 'margin-top:8px' },
                o.upload ? fileButton(path, o.upload) : null,
                saved.set ? h('button', {
                    type: 'button', class: 'ccs-link',
                    onclick: function () { delete S.form[p][f]; delete S.secretEdit[path]; render(); }
                }, 'Keep the saved value') : null
            ),
            fieldFooter(path, help)
        );
    }

    function fileButton(path, accept) {
        var input = h('input', {
            type: 'file', accept: accept, class: 'ccs-sr', id: fieldId(path) + '-file', tabindex: '-1',
            onchange: function (ev) {
                var file = ev.target.files[0];
                if (!file) {
                    return;
                }
                if (file.size > 64 * 1024) {
                    toast('That file is too large to be a key file.', 'error');
                    return;
                }
                file.text().then(function (text) {
                    onEdit(path, text);
                    render();
                    toast('Key file loaded. It is sent to the server only when you test or save.');
                });
            }
        });
        return h('span', null, input,
            h('button', { type: 'button', class: 'ccs-btn ccs-btn--sm', onclick: function () { input.click(); } }, 'Upload key file'));
    }

    function advanced(title, body, open) {
        var key = S.view + ':' + S.step + ':' + title;
        if (open) {
            S.openDetails[key] = true;
        }
        return h('details', {
            class: 'ccs-advanced', open: !!S.openDetails[key],
            ontoggle: function (ev) { S.openDetails[key] = ev.target.open; }
        },
            h('summary', null, title),
            h('div', { class: 'ccs-advanced__body' }, body));
    }

    function callout(kind, title, body) {
        return h('div', { class: 'ccs-callout' + (kind ? ' ccs-callout--' + kind : ''), role: kind === 'error' ? 'alert' : null },
            h('div', null,
                title ? h('p', { class: 'ccs-callout__title' }, title) : null,
                body));
    }

    function focusLater(id) {
        setTimeout(function () {
            var el = document.getElementById(id);
            if (el) {
                el.focus();
            }
        }, 0);
    }

    function icon(name, extra) {
        return h('span', { class: 'ccs-icon ccs-icon--' + name + (extra ? ' ' + extra : ''), 'aria-hidden': 'true' });
    }

    // Provider logos come from the SVG Logos set (CC0), see THIRD-PARTY-NOTICES.md.
    function logo(p, cls) {
        var files = { s3: 'aws-s3.svg', azure: 'azure.svg', gcs: 'google-cloud.svg' };
        if (!files[p]) {
            return null;
        }
        return h('img', { class: cls || 'ccs-choice__logo', src: LOGO_BASE + files[p], alt: '', width: 32, height: 32 });
    }

    /* ---------- top status ---------- */

    function renderStatus() {
        statusEl.textContent = '';
        if (!S.data) {
            return;
        }
        var pill;
        if (S.data.enabled) {
            pill = h('span', { class: 'ccs-pill ccs-pill--on' }, logo(S.data.settings.provider, 'ccs-pill__logo'), 'On · ' + providerInfo(S.data.settings.provider).label);
        } else if (isConfigured()) {
            pill = h('span', { class: 'ccs-pill ccs-pill--off' }, 'Switched off');
        } else {
            pill = h('span', { class: 'ccs-pill ccs-pill--off' }, 'Not set up');
        }
        statusEl.appendChild(pill);
    }

    /* ---------- views ---------- */

    function render() {
        var active = document.activeElement && document.activeElement.id;
        renderStatus();
        document.querySelectorAll('.ccs-tab').forEach(function (tab) {
            var selected = tab.getAttribute('data-view') === S.view;
            tab.setAttribute('aria-selected', selected ? 'true' : 'false');
            tab.setAttribute('tabindex', selected ? '0' : '-1');
        });
        main.setAttribute('aria-labelledby', 'tab-' + S.view);
        main.removeAttribute('aria-busy');
        main.textContent = '';

        var views = { overview: viewOverview, setup: viewSetup, migrate: viewMigrate, activity: viewActivity };
        main.appendChild(views[S.view]());

        if (active) {
            var again = document.getElementById(active);
            if (again && again !== document.activeElement) {
                again.focus();
            }
        }
    }

    function go(view, step) {
        S.view = view;
        if (step !== undefined) {
            S.step = step;
        }
        if (history.replaceState) {
            history.replaceState(null, '', '#' + view);
        }
        render();
        if (view === 'activity' && !S.log) {
            loadLog();
        }
        main.focus({ preventScroll: true });
        window.scrollTo(0, 0);
    }

    /* Overview */

    function viewOverview() {
        var d = S.data;
        var st = d.settings;
        var p = providerInfo(st.provider);
        var hero;

        if (!isConfigured()) {
            hero = heroCard('new', 'Not set up',
                'All files are stored on this server. Set up a bucket in Amazon S3, Azure Blob Storage or Google Cloud Storage to keep assets in the cloud instead.',
                [h('button', { type: 'button', class: 'ccs-btn ccs-btn--primary', onclick: function () { go('setup', 0); } }, 'Start setup')]);
        } else if (!d.enabled) {
            hero = heroCard('off', 'Switched off',
                'Files are still written to this server. Catlyn tests the connection again before switching on.',
                [
                    h('button', { type: 'button', class: 'ccs-btn ccs-btn--primary', onclick: enableFlow }, busyLabel('enable', 'Switch on')),
                    h('button', { type: 'button', class: 'ccs-btn', onclick: function () { go('setup', 0); } }, 'Edit setup')
                ]);
        } else {
            hero = heroCard('on', 'Active',
                'New ' + st.storages.map(storageLabel).join(', ').toLowerCase() + ' are written to ' + p.label + ' (' + containerWord(st.provider) + ' ' + st.bucket + ').',
                [
                    h('button', { type: 'button', class: 'ccs-btn', onclick: function () { go('setup', 0); } }, 'Edit setup'),
                    h('button', { type: 'button', class: 'ccs-btn ccs-btn--danger', onclick: disableFlow }, busyLabel('disable', 'Switch off'))
                ]);
        }

        var facts = isConfigured() ? h('dl', { class: 'ccs-facts' },
            fact('Provider', p.label),
            fact(st.provider === 'azure' ? 'Container' : 'Bucket', st.bucket + (st.prefix ? ' / ' + st.prefix : '')),
            fact('Files in the cloud', st.storages.map(storageLabel).join(', ')),
            fact('Delivery', deliveryLabel(st.delivery.mode)),
            fact('Read fallback', st.readFallback ? 'On, missing files come from this server' : 'Off'),
            fact('Last change', when(d.updatedAt))
        ) : null;

        var notes = [];
        if (!d.dedicatedKey && isConfigured()) {
            notes.push(callout('warning', 'Use a dedicated encryption key',
                h('p', null, 'Credentials are encrypted with the application secret. Set CATLYN_CLOUD_STORAGE_KEY so rotating the app secret never locks you out of cloud storage. The README shows how.')));
        }
        var missing = d.providers.filter(function (x) { return x.value === st.provider && !x.installed; })[0];
        if (missing && isConfigured()) {
            notes.push(callout('error', p.label + ' support is not installed',
                h('p', null, 'Run composer require ' + missing.package + ' on the server, then reload this page.')));
        }

        return h('div', { class: 'ccs-grid' },
            h('section', { class: 'ccs-col-8 ccs-stack' },
                h('div', { class: 'ccs-card' }, hero, facts),
                notes,
                runsCard(5, true)
            ),
            h('aside', { class: 'ccs-col-4 ccs-stack' }, healthCard(), activityCard())
        );
    }

    function heroCard(state, title, text, actions) {
        var provider = state === 'new' ? null : logo(S.data.settings.provider, 'ccs-hero__logo');
        return h('div', { class: 'ccs-hero' },
            h('div', { class: 'ccs-hero__head' }, provider,
                h('h2', { class: 'ccs-hero__title ccs-status ccs-status--' + state }, title)),
            h('p', null, text),
            h('div', { class: 'ccs-row ccs-hero__actions' }, actions));
    }

    function fact(dt, dd) {
        return h('div', { class: 'ccs-fact' }, h('dt', null, dt), h('dd', null, dd || '–'));
    }

    function busyLabel(key, text) {
        return S.busy === key ? [h('span', { class: 'ccs-spinner', 'aria-hidden': 'true' }), text + '…'] : text;
    }

    function healthCard() {
        var body;
        if (S.healthBusy) {
            body = h('div', { class: 'ccs-loading', role: 'status' }, h('span', { class: 'ccs-spinner', 'aria-hidden': 'true' }), 'Checking…');
        } else if (!S.health) {
            body = h('p', { class: 'ccs-muted' }, 'Checks the database tables, encryption key, provider package and, when switched on, a live write and read.');
        } else {
            body = h('ul', { class: 'ccs-checks' }, S.health.checks.map(checkItem));
        }
        return h('section', { class: 'ccs-card', 'aria-labelledby': 'ccs-health-title' },
            h('div', { class: 'ccs-card__head' },
                h('h2', { class: 'ccs-card__title', id: 'ccs-health-title' }, 'Health'),
                S.health ? statusPill(S.health.status) : null),
            h('div', { class: 'ccs-card__body ccs-stack' }, body,
                h('button', { type: 'button', class: 'ccs-btn', onclick: runHealth, disabled: S.healthBusy }, S.health ? 'Check again' : 'Run health check'))
        );
    }

    function statusPill(status) {
        var map = { ok: ['on', 'Healthy'], warning: ['warning', 'Needs attention'], error: ['error', 'Problem'] };
        var m = map[status] || ['off', status];
        return h('span', { class: 'ccs-pill ccs-pill--' + m[0] }, m[1]);
    }

    function checkItem(c) {
        var icons = { ok: 'check', failed: 'x', error: 'x', warning: 'triangle-alert', info: 'info', pending: 'loader-circle', skipped: 'minus' };
        var status = c.status || 'info';
        return h('li', null,
            h('span', { class: 'ccs-checks__icon ccs-checks__icon--' + status, 'aria-hidden': 'true' }, icon(icons[status] || 'info', status === 'pending' ? 'ccs-icon--spin' : '')),
            h('div', { class: 'ccs-checks__main' },
                h('div', { class: 'ccs-row' },
                    h('span', { class: 'ccs-checks__label' }, c.label),
                    h('span', { class: 'ccs-sr' }, ' – ' + status),
                    h('span', { class: 'ccs-spacer' }),
                    c.ms !== undefined && c.ms !== null ? h('span', { class: 'ccs-checks__time' }, c.ms + ' ms') : null),
                c.message ? h('p', { class: 'ccs-small ccs-muted' }, c.message) : null,
                c.fix ? h('p', { class: 'ccs-checks__fix' }, h('strong', null, 'How to fix: '), c.fix) : null,
                c.detail ? h('details', { class: 'ccs-detail' }, h('summary', null, 'Technical details'), h('pre', null, c.detail)) : null
            ));
    }

    function activityCard() {
        var entries = (S.data.log || []).slice(0, 5);
        return h('section', { class: 'ccs-card', 'aria-labelledby': 'ccs-activity-title' },
            h('div', { class: 'ccs-card__head' },
                h('h2', { class: 'ccs-card__title', id: 'ccs-activity-title' }, 'Recent activity'),
                h('button', { type: 'button', class: 'ccs-link', onclick: function () { go('activity'); } }, 'See all')),
            h('div', { class: 'ccs-card__body' },
                entries.length ? h('ul', { class: 'ccs-checks' }, entries.map(function (e) {
                    return h('li', null, h('div', { class: 'ccs-checks__main' },
                        h('p', null, e.message),
                        h('p', { class: 'ccs-small ccs-muted' }, when(e.created_at) + (e.user_name ? ' · ' + e.user_name : ''))));
                })) : h('p', { class: 'ccs-muted' }, 'Nothing yet.')));
    }

    /* Setup wizard */

    function viewSetup() {
        if (!S.form) {
            resetForm();
        }
        var stepErrors = {};
        Object.keys(S.errors).forEach(function (k) { stepErrors[stepOfPath(k)] = true; });

        var nav = h('ol', { class: 'ccs-steps', 'aria-label': 'Setup steps' }, STEPS.map(function (s, i) {
            var cls = 'ccs-step' + (i < S.step ? ' ccs-step--done' : '') + (stepErrors[i] ? ' ccs-step--error' : '');
            return h('li', null, h('button', {
                type: 'button', class: cls, 'aria-current': i === S.step ? 'step' : null, disabled: i > S.step + 0 && !canJump(i),
                onclick: function () { S.step = i; render(); }
            },
                h('span', { class: 'ccs-step__num', 'aria-hidden': 'true' }, i < S.step && !stepErrors[i] ? icon('check') : String(i + 1)),
                h('span', null, h('span', { class: 'ccs-step__label' }, s.label), h('span', { class: 'ccs-step__hint' }, s.hint))
            ));
        }));

        var content = [stepView(S.step)];
        if (S.formError) {
            content.unshift(callout('error', S.formError.title, h('p', null, S.formError.text)));
        }

        return h('div', { class: 'ccs-wizard' },
            nav,
            h('section', { class: 'ccs-card', 'aria-labelledby': 'ccs-step-title' },
                h('div', { class: 'ccs-card__head' },
                    h('div', null,
                        h('p', { class: 'ccs-small ccs-muted' }, 'Step ' + (S.step + 1) + ' of ' + STEPS.length),
                        h('h2', { class: 'ccs-card__title', id: 'ccs-step-title' }, stepTitle(S.step)))),
                h('div', { class: 'ccs-card__body' }, content),
                stepFooter(S.step))
        );
    }

    function canJump(i) {
        // Steps before the test can be visited freely once a bucket is configured.
        return isConfigured() && i <= 3;
    }

    function stepTitle(i) {
        return [
            'Where should Catlyn store files?',
            'Connect to your ' + providerInfo(provider()).label + ' ' + containerWord(),
            'Choose which files move and how visitors get them',
            'Test the connection',
            'Review and save'
        ][i];
    }

    function stepView(i) {
        return [stepProvider, stepConnection, stepFiles, stepTest, stepReview][i]();
    }

    function stepFooter(i) {
        var back = i > 0 ? h('button', { type: 'button', class: 'ccs-btn ccs-btn--ghost', onclick: function () { S.step = i - 1; S.formError = null; render(); } }, 'Back') : null;
        var cancel = h('button', { type: 'button', class: 'ccs-btn ccs-btn--ghost', onclick: function () { resetForm(); go('overview'); } }, 'Discard changes');
        var primary;

        if (i < 3) {
            primary = h('button', { type: 'button', class: 'ccs-btn ccs-btn--primary', onclick: function () { next(i); } }, 'Continue');
        } else if (i === 3) {
            primary = testIsCurrent()
                ? h('button', { type: 'button', class: 'ccs-btn ccs-btn--primary', onclick: function () { S.step = 4; render(); } }, 'Continue')
                : h('button', { type: 'button', class: 'ccs-btn ccs-btn--primary', onclick: runTest, disabled: S.testing }, S.testing ? [h('span', { class: 'ccs-spinner', 'aria-hidden': 'true' }), 'Testing…'] : (S.test ? 'Test again' : 'Run test'));
        } else {
            primary = reviewPrimary();
        }

        var secondary = i === 4 ? reviewSecondary() : null;
        return h('div', { class: 'ccs-card__foot' }, cancel, h('span', { class: 'ccs-spacer' }), back, secondary, primary);
    }

    function next(i) {
        var errs = clientErrors(i);
        S.errors = errs;
        if (Object.keys(errs).length) {
            render();
            focusLater(fieldId(Object.keys(errs)[0]));
            return;
        }
        S.step = i + 1;
        S.formError = null;
        render();
        document.getElementById('ccs-step-title').focus && focusLater('ccs-step-title');
    }

    function stepProvider() {
        var options = S.data.providers.map(function (p) {
            var desc = {
                s3: 'Amazon S3 and S3-compatible services such as Cloudflare R2, MinIO, Wasabi or DigitalOcean Spaces.',
                azure: 'Azure Blob Storage with keys, SAS, managed identity or a service principal.',
                gcs: 'Google Cloud Storage with a service account key or workload identity.'
            }[p.value];
            return {
                value: p.value, title: p.label, desc: desc, logo: logo(p.value), disabled: !p.installed,
                tag: p.installed ? null : 'Needs composer require ' + p.package
            };
        });
        return [
            h('p', { class: 'ccs-muted', style: 'margin-bottom:18px' }, 'Catlyn keeps the original files and generated images in the provider you pick. Everything else (cache, temporary files, logs) stays on this server.'),
            choiceField({ path: 'provider', legend: 'Storage provider', options: options })
        ];
    }

    function stepConnection() {
        var p = provider();
        var word = containerWord(p);
        var common = [
            textField({
                path: 'bucket',
                label: p === 'azure' ? 'Container name' : 'Bucket name',
                placeholder: p === 'azure' ? 'catlyn-assets' : 'my-company-catlyn',
                help: 'The ' + word + ' must already exist. Catlyn never creates or deletes ' + word + 's.',
                mono: true
            })
        ];
        var extra = [
            textField({
                path: 'prefix', label: 'Folder inside the ' + word, optional: true, mono: true, placeholder: 'catlyn/production',
                help: 'Use this to share one ' + word + ' between environments. Files go to <folder>/assets, <folder>/thumbnails and so on.'
            })
        ];
        var fields;

        if (p === 's3') {
            fields = [
                h('datalist', { id: 'ccs-s3-regions' }, S3_REGIONS.map(function (r) { return h('option', { value: r }); })),
                h('div', { class: 'ccs-field-row' }, common[0],
                    textField({ path: 's3.region', label: 'Region', list: 'ccs-s3-regions', mono: true, placeholder: 'eu-central-1', help: 'Shown next to the bucket in the AWS console.' })),
                h('div', { class: 'ccs-field' }),
                choiceField({
                    path: 's3.authMode', legend: 'How should Catlyn sign in?', options: [
                        { value: 'keys', title: 'Access key', desc: 'An IAM user access key ID and secret.' },
                        { value: 'default_chain', title: 'IAM role on the server', desc: 'Instance profile, ECS task role, EKS IRSA or AWS_* environment variables.' }
                    ]
                })
            ];
            if (S.form.s3.authMode === 'keys') {
                fields.push(h('div', { class: 'ccs-field-row', style: 'margin-top:18px' },
                    textField({ path: 's3.accessKeyId', label: 'Access key ID', mono: true, placeholder: 'AKIA…' }),
                    secretField({ provider: 's3', field: 'secretAccessKey', label: 'Secret access key' })));
            }
            extra.push(
                textField({ path: 's3.endpoint', label: 'Custom endpoint', optional: true, mono: true, placeholder: 'https://<account>.r2.cloudflarestorage.com', help: 'Only for S3-compatible services. Leave empty for Amazon S3.' }),
                checkField({ path: 's3.pathStyle', label: 'Use path-style addresses', desc: 'Needed by MinIO and some other S3-compatible services.' }),
                selectField({
                    path: 's3.aclMode', label: 'Object ownership', options: [
                        ['owner_enforced', 'Bucket owner enforced (recommended, ACLs disabled)'],
                        ['acl', 'Object ACLs (older buckets with ACLs enabled)']
                    ], help: 'New AWS buckets disable ACLs. Use the second option only if your bucket still uses them.'
                }),
                selectField({
                    path: 's3.storageClass', label: 'Storage class', options: [
                        ['', 'Standard (default)'], ['INTELLIGENT_TIERING', 'Intelligent-Tiering'], ['STANDARD_IA', 'Standard-IA'], ['ONEZONE_IA', 'One Zone-IA']
                    ]
                }),
                selectField({
                    path: 's3.encryption', label: 'Server-side encryption', options: [
                        ['none', 'Bucket default'], ['AES256', 'S3 managed keys (SSE-S3)'], ['aws:kms', 'AWS KMS (SSE-KMS)']
                    ]
                })
            );
            if (S.form.s3.encryption === 'aws:kms') {
                extra.push(textField({ path: 's3.kmsKeyId', label: 'KMS key ID or ARN', optional: true, mono: true, help: 'Leave empty to use the AWS managed key.' }));
            }
        } else if (p === 'azure') {
            var mode = S.form.azure.authMode;
            fields = [
                common[0],
                selectField({
                    path: 'azure.authMode', label: 'How should Catlyn sign in?', options: [
                        ['connection_string', 'Connection string'],
                        ['shared_key', 'Account name and access key'],
                        ['sas', 'Shared access signature (SAS) token'],
                        ['managed_identity', 'Managed identity (Azure VM, App Service, AKS)'],
                        ['workload_identity', 'Workload identity (AKS federated)'],
                        ['service_principal', 'Service principal (app registration)']
                    ], help: {
                        connection_string: 'Simplest option. The connection string includes the account key.',
                        shared_key: 'Storage account → Security + networking → Access keys.',
                        sas: 'The token needs read, write, delete, list and create permissions on the container.',
                        managed_identity: 'Give the identity the "Storage Blob Data Contributor" role on the container.',
                        workload_identity: 'Uses AZURE_CLIENT_ID, AZURE_TENANT_ID and AZURE_FEDERATED_TOKEN_FILE set by AKS. Needs "Storage Blob Data Contributor".',
                        service_principal: 'Give the app registration the "Storage Blob Data Contributor" role on the container.'
                    }[mode]
                })
            ];
            if (mode === 'connection_string') {
                fields.push(secretField({ provider: 'azure', field: 'connectionString', label: 'Connection string', placeholder: 'DefaultEndpointsProtocol=https;AccountName=…', help: 'Storage account → Access keys → Connection string.' }));
            } else {
                fields.push(textField({ path: 'azure.accountName', label: 'Storage account name', mono: true, placeholder: 'mycompanystorage' }));
            }
            if (mode === 'shared_key') {
                fields.push(secretField({ provider: 'azure', field: 'accountKey', label: 'Access key' }));
            }
            if (mode === 'sas') {
                fields.push(secretField({ provider: 'azure', field: 'sasToken', label: 'SAS token', placeholder: 'sv=2022-11-02&ss=b&…' }));
            }
            if (mode === 'managed_identity') {
                fields.push(textField({ path: 'azure.clientId', label: 'Client ID of a user-assigned identity', optional: true, mono: true, help: 'Leave empty for the system-assigned identity.' }));
            }
            if (mode === 'service_principal') {
                fields.push(h('div', { class: 'ccs-field-row', style: 'margin-top:18px' },
                    textField({ path: 'azure.tenantId', label: 'Directory (tenant) ID', mono: true }),
                    textField({ path: 'azure.clientId', label: 'Application (client) ID', mono: true })));
                fields.push(secretField({ provider: 'azure', field: 'clientSecret', label: 'Client secret' }));
            }
            extra.push(
                textField({ path: 'azure.endpoint', label: 'Custom blob endpoint', optional: true, mono: true, placeholder: 'https://mycompanystorage.blob.core.windows.net', help: 'For sovereign clouds, private endpoints or Azurite.' }),
                checkField({ path: 'azure.publicContainer', label: 'The container allows anonymous read access', desc: 'Needed for public delivery. Azure sets this on the container, not per file.' })
            );
        } else {
            fields = [
                common[0],
                choiceField({
                    path: 'gcs.authMode', legend: 'How should Catlyn sign in?', options: [
                        { value: 'service_account', title: 'Service account key', desc: 'A JSON key file for a service account.' },
                        { value: 'adc', title: 'Application default credentials', desc: 'GKE workload identity, the VM\'s service account or GOOGLE_APPLICATION_CREDENTIALS.' }
                    ]
                })
            ];
            if (S.form.gcs.authMode === 'service_account') {
                fields.push(h('div', { style: 'margin-top:18px' }, secretField({
                    provider: 'gcs', field: 'serviceAccountJson', label: 'Service account key (JSON)', textarea: true, upload: 'application/json,.json',
                    placeholder: '{ "type": "service_account", … }', help: 'The account needs the "Storage Object Admin" role on the bucket.'
                })));
            }
            fields.push(textField({ path: 'gcs.projectId', label: 'Project ID', optional: true, mono: true, help: 'Taken from the key file when empty.' }));
            extra.push(
                checkField({ path: 'gcs.uniformAccess', label: 'Uniform bucket-level access is on', desc: 'Recommended by Google and the default for new buckets. Turn off only for buckets that use per-object ACLs.' }),
                textField({ path: 'gcs.apiEndpoint', label: 'Custom API endpoint', optional: true, mono: true, help: 'For private service connect or an emulator.' })
            );
        }

        var hasAdvancedError = Object.keys(S.errors).some(function (k) {
            return ['prefix', 's3.endpoint', 's3.kmsKeyId', 'azure.endpoint', 'gcs.apiEndpoint'].indexOf(k) !== -1;
        });
        return [fields, advanced('Advanced options', extra, hasAdvancedError || !!S.form.prefix)];
    }

    function stepFiles() {
        var f = S.form;
        var storages = S.data.storages.map(function (s) {
            var id = fieldId('storages') + '-' + s.value;
            var checked = f.storages.indexOf(s.value) !== -1;
            return h('label', { class: 'ccs-check' + (s.available ? '' : ' ccs-check--disabled'), for: id },
                h('input', {
                    type: 'checkbox', id: id, checked: checked, disabled: !s.available,
                    onchange: function (ev) {
                        var list = f.storages.filter(function (v) { return v !== s.value; });
                        if (ev.target.checked) {
                            list.push(s.value);
                        }
                        onEdit('storages', list);
                    }
                }),
                h('span', { class: 'ccs-check__text' }, h('strong', null, s.label), h('span', { class: 'ccs-help' }, s.available ? s.help : 'Not available in this installation.')));
        });

        var mode = f.delivery.mode;
        var deliveryOptions = [
            { value: 'app', title: 'Through Catlyn', desc: 'Same URLs as today. Catlyn reads the file from the cloud and serves it. Works with private buckets.' },
            { value: 'cdn', title: 'CDN', desc: 'Links point to your CDN (CloudFront, Azure Front Door, Cloud CDN, Cloudflare…) in front of the ' + containerWord() + '.' },
            { value: 'public', title: 'Public ' + containerWord() + ' URLs', desc: 'Links go straight to the provider. Files must be publicly readable.' },
            { value: 'signed', title: 'Signed, expiring links', desc: 'Private ' + containerWord() + ', links stop working after a set time. Pages with these links must not be cached longer.' }
        ];

        var deliveryExtra = [];
        if (mode === 'cdn') {
            deliveryExtra.push(textField({ path: 'delivery.cdnBaseUrl', label: 'CDN address', mono: true, placeholder: 'https://cdn.example.com', help: 'Point the CDN origin at the ' + containerWord() + (f.prefix ? ' and folder ' + f.prefix : '') + '. Catlyn adds /assets/… and /thumbnails/… to this address.' }));
        }
        if (mode === 'signed') {
            deliveryExtra.push(textField({ path: 'delivery.signedTtl', label: 'Links stay valid for (seconds)', type: 'number', min: 60, max: 604800, inputmode: 'numeric', help: '3600 is one hour, 86400 is one day.' }));
        }
        if (mode === 'public' && provider() === 'azure' && !f.azure.publicContainer) {
            deliveryExtra.push(callout('warning', 'The container must allow anonymous read access', h('p', null, 'Turn on blob-level public access for the container in Azure, then tick "The container allows anonymous read access" under Connection → Advanced options.')));
        }
        if (mode === 'public' && provider() === 'gcs' && f.gcs.uniformAccess) {
            deliveryExtra.push(callout(null, 'Make the bucket readable', h('p', null, 'With uniform access, grant "Storage Object Viewer" to allUsers on the bucket (or the folder) in Google Cloud.')));
        }
        if (mode === 'public' && provider() === 's3' && f.s3.aclMode === 'owner_enforced') {
            deliveryExtra.push(callout(null, 'Make the bucket readable', h('p', null, 'With ACLs disabled, add a bucket policy that allows s3:GetObject on the assets and thumbnails folders. The README has an example.')));
        }

        return [
            h('fieldset', { class: 'ccs-fieldset', 'aria-describedby': errorFor('storages') ? fieldId('storages') + '-error' : null },
                h('legend', null, 'Keep these files in the cloud'),
                storages, fieldFooter('storages', null)),
            h('div', { style: 'margin-top:26px' }, choiceField({ path: 'delivery.mode', legend: 'How visitors get images and files', options: deliveryOptions, columns: 2 })),
            deliveryExtra.length ? h('div', { style: 'margin-top:18px' }, deliveryExtra) : null,
            advanced('Advanced options', [
                checkField({ path: 'readFallback', label: 'Read from this server when a file is not in the cloud yet', desc: 'Keeps every file reachable while you copy existing files. Turn off once all files are copied.' }),
                textField({ path: 'delivery.cacheControl', label: 'Cache-Control for new files', mono: true, help: 'Sent with assets and thumbnails. Catlyn adds a version to links, so a long cache time is safe.' }),
                h('div', { class: 'ccs-field-row', style: 'margin-top:18px' },
                    textField({ path: 'network.connectTimeout', label: 'Connect timeout (seconds)', type: 'number', min: 1, max: 60 }),
                    textField({ path: 'network.timeout', label: 'Request timeout (seconds)', type: 'number', min: 5, max: 3600 })),
                textField({ path: 'network.retries', label: 'Retries on temporary errors', type: 'number', min: 0, max: 10 })
            ], Object.keys(S.errors).some(function (k) { return /^(network|delivery\.cacheControl|readFallback)/.test(k); }))
        ];
    }

    function stepTest() {
        var intro = h('p', { class: 'ccs-muted' }, 'Catlyn writes a small file into ' + (S.form.prefix ? S.form.prefix + '/' : '') + '.catlyn-check/ in the ' + containerWord() + ' ' + S.form.bucket + ', reads it back, checks the delivery link and deletes it. Nothing else is touched.');

        if (S.testing) {
            return [intro, h('div', { class: 'ccs-loading', role: 'status' }, h('span', { class: 'ccs-spinner', 'aria-hidden': 'true' }), 'Talking to ' + providerInfo(provider()).label + '…')];
        }
        if (!S.test) {
            return [intro];
        }

        var stale = S.testedKey !== formKey();
        var t = S.test;
        var summary;
        if (stale) {
            summary = callout('warning', 'Settings changed since the last test', h('p', null, 'Run the test again before saving.'));
        } else if (t.ok) {
            var warnings = t.steps.filter(function (s) { return s.status === 'warning'; }).length;
            summary = callout(warnings ? 'warning' : 'success',
                warnings ? 'Connected, with a warning' : 'All checks passed',
                h('p', null, warnings ? 'Catlyn can store files. Check the warning below before you switch on.' : 'Catlyn can write, read and delete files in ' + S.form.bucket + ' (' + t.durationMs + ' ms).'));
        } else {
            summary = callout('error', 'The test did not pass', h('p', null, 'Follow the fix below, go back to change the settings, then test again.'));
        }
        return [intro, h('div', { style: 'margin-top:16px', 'aria-live': 'polite' }, summary,
            h('ul', { class: 'ccs-checks', style: 'margin-top:14px' }, t.steps.map(checkItem)))];
    }

    function stepReview() {
        var f = S.form;
        var p = providerInfo(f.provider);
        var rows = [
            ['Provider', p.label],
            [f.provider === 'azure' ? 'Container' : 'Bucket', f.bucket + (f.prefix ? ' / ' + f.prefix : '')],
            ['Sign-in', authLabel()],
            ['Files in the cloud', f.storages.map(storageLabel).join(', ')],
            ['Delivery', deliveryLabel(f.delivery.mode) + (f.delivery.mode === 'cdn' ? ' (' + f.delivery.cdnBaseUrl + ')' : '')],
            ['Read from this server when missing', f.readFallback ? 'Yes' : 'No']
        ];
        var notes = [];
        if (!testIsCurrent()) {
            notes.push(callout('warning', 'Not tested yet', h('p', null, S.data.enabled
                ? 'Cloud storage is on, so Catlyn tests these settings again when you save and keeps the old ones if the test fails.'
                : 'You can save now, but Catlyn only switches on after a passing test.')));
        }
        if (!S.data.enabled) {
            notes.push(callout(null, 'What happens when you switch on', h('ul', null,
                h('li', null, 'New uploads and new thumbnails are written to the ' + containerWord() + '.'),
                h('li', null, 'Existing files stay on this server and keep working. Copy them under Move files when convenient.'),
                h('li', null, 'You can switch off at any time. Copy files back first so nothing is missing.'))));
        }
        return [
            h('dl', { class: 'ccs-facts ccs-facts--boxed' }, rows.map(function (r) { return fact(r[0], r[1]); })),
            h('div', { class: 'ccs-stack' }, notes)
        ];
    }

    function authLabel() {
        var f = S.form;
        if (f.provider === 's3') {
            return f.s3.authMode === 'keys' ? 'Access key ' + (f.s3.accessKeyId || '') : 'IAM role on the server';
        }
        if (f.provider === 'azure') {
            return {
                connection_string: 'Connection string', shared_key: 'Account key', sas: 'SAS token',
                managed_identity: 'Managed identity', workload_identity: 'Workload identity', service_principal: 'Service principal'
            }[f.azure.authMode];
        }
        return f.gcs.authMode === 'adc' ? 'Application default credentials' : 'Service account key';
    }

    function reviewPrimary() {
        if (S.data.enabled) {
            return h('button', { type: 'button', class: 'ccs-btn ccs-btn--primary', onclick: function () { save(false); }, disabled: !!S.busy }, busyLabel('save', 'Save changes'));
        }
        if (testIsCurrent()) {
            return h('button', { type: 'button', class: 'ccs-btn ccs-btn--primary', onclick: function () { save(true); }, disabled: !!S.busy }, busyLabel('save', 'Save and switch on'));
        }
        return h('button', { type: 'button', class: 'ccs-btn ccs-btn--primary', onclick: function () { save(false); }, disabled: !!S.busy }, busyLabel('save', 'Save settings'));
    }

    function reviewSecondary() {
        if (!S.data.enabled && testIsCurrent()) {
            return h('button', { type: 'button', class: 'ccs-btn', onclick: function () { save(false); }, disabled: !!S.busy }, 'Save without switching on');
        }
        return null;
    }

    /* Move files */

    function viewMigrate() {
        var available = S.data.storages.filter(function (s) { return s.available; });
        if (!S.migrate.storage && available.length) {
            S.migrate.storage = (S.data.settings.storages[0]) || available[0].value;
        }
        var configured = isConfigured();
        var m = S.migrate;
        var cmd = 'bin/console catlyn:cloud-storage:migrate --storage=' + (m.storage || 'asset') + (m.direction === 'to-local' ? ' --direction=to-local' : '') + (m.dryRun ? ' --dry-run' : '');

        var form = h('div', null,
            h('div', { class: 'ccs-field' },
                h('label', { class: 'ccs-label', for: 'mig-storage' }, 'Files to copy'),
                h('select', {
                    class: 'ccs-select', id: 'mig-storage', disabled: !configured,
                    onchange: function (ev) { m.storage = ev.target.value; render(); }
                }, available.map(function (s) { return h('option', { value: s.value, selected: s.value === m.storage }, s.label); }))),
            h('fieldset', { class: 'ccs-fieldset', style: 'margin-top:18px' },
                h('legend', null, 'Direction'),
                h('div', { class: 'ccs-choices' },
                    [['to-cloud', 'To the cloud', 'Copies files from this server into the ' + containerWord(S.data.settings.provider) + '. Files already there with the same size are skipped.'],
                        ['to-local', 'Back to this server', 'Copies files from the cloud to this server, for example before switching off.']].map(function (o) {
                        return h('label', { class: 'ccs-choice', for: 'mig-dir-' + o[0] },
                            h('input', { type: 'radio', name: 'mig-dir', id: 'mig-dir-' + o[0], checked: m.direction === o[0], disabled: !configured, onchange: function () { m.direction = o[0]; render(); } }),
                            h('span', { class: 'ccs-choice__box' }, h('span', null, h('span', { class: 'ccs-choice__title' }, o[1]), h('span', { class: 'ccs-choice__desc' }, o[2]))));
                    }))),
            h('div', { class: 'ccs-field', style: 'margin-top:18px' },
                h('label', { class: 'ccs-check' },
                    h('input', { type: 'checkbox', id: 'mig-dry', checked: m.dryRun, disabled: !configured, onchange: function (ev) { m.dryRun = ev.target.checked; render(); } }),
                    h('span', { class: 'ccs-check__text' }, h('strong', null, 'Only count, do not copy'), h('span', { class: 'ccs-help' }, 'Shows how many files and bytes would be copied.'))))
        );

        var runCard = h('section', { class: 'ccs-card', 'aria-labelledby': 'mig-title' },
            h('div', { class: 'ccs-card__head' }, h('h2', { class: 'ccs-card__title', id: 'mig-title' }, 'Copy files')),
            h('div', { class: 'ccs-card__body' },
                configured ? form : callout('warning', 'Set up cloud storage first', h('p', null, 'Copying needs a working bucket or container.')),
                configured ? h('div', { style: 'margin-top:18px' },
                    h('p', { class: 'ccs-small ccs-muted', style: 'margin-bottom:6px' }, 'For very large libraries you can run the same copy on the server:'),
                    h('div', { class: 'ccs-code' }, h('code', null, cmd),
                        h('button', { type: 'button', class: 'ccs-btn ccs-btn--sm', onclick: function () { copyText(cmd); } }, icon('copy'), 'Copy'))) : null),
            h('div', { class: 'ccs-card__foot' },
                h('button', { type: 'button', class: 'ccs-btn ccs-btn--primary', onclick: startMigration, disabled: !configured || !!S.busy },
                    busyLabel('migrate', m.dryRun ? 'Start count' : 'Start copying'))));

        var guide = h('section', { class: 'ccs-card', 'aria-labelledby': 'mig-guide' },
            h('div', { class: 'ccs-card__head' }, h('h2', { class: 'ccs-card__title', id: 'mig-guide' }, 'Recommended rollout')),
            h('div', { class: 'ccs-card__body' }, h('ol', { class: 'ccs-rollout' },
                h('li', null, h('strong', null, 'Set up and test. '), 'Nothing changes for editors yet.'),
                h('li', null, h('strong', null, 'Switch on. '), 'New files go to the cloud, older files are still read from this server.'),
                h('li', null, h('strong', null, 'Copy assets, then thumbnails and versions. '), 'Safe to stop and start again; finished files are skipped.'),
                h('li', null, h('strong', null, 'Run the copy once more '), 'to catch files changed during the first run.'),
                h('li', null, h('strong', null, 'Turn off "Read from this server when missing" '), 'in Setup → Files & delivery → Advanced options.'))));

        return h('div', { class: 'ccs-grid' },
            h('div', { class: 'ccs-col-8' }, runCard),
            h('div', { class: 'ccs-col-4' }, guide),
            h('div', { class: 'ccs-col-12' }, runsCard(20, false)));
    }

    function runsCard(limit, compact) {
        var runs = (S.data.runs || []).slice(0, limit);
        if (compact && !runs.length) {
            return null;
        }
        var body = runs.length ? h('div', { class: 'ccs-table-wrap' }, h('table', { class: 'ccs-table' },
            h('caption', { class: 'ccs-sr' }, 'Copy runs, newest first'),
            h('thead', null, h('tr', null,
                h('th', { scope: 'col' }, 'Run'), h('th', { scope: 'col' }, 'Files'), h('th', { scope: 'col' }, 'Status'),
                h('th', { scope: 'col' }, 'Progress'), compact ? null : h('th', { scope: 'col' }, 'Started'), compact ? null : h('th', { scope: 'col' }, h('span', { class: 'ccs-sr' }, 'Actions')))),
            h('tbody', null, runs.map(function (r) { return runRow(r, compact); }))))
            : h('p', { class: 'ccs-empty' }, 'No copies yet.');

        return h('section', { class: 'ccs-card', 'aria-labelledby': 'runs-title-' + (compact ? 'c' : 'f') },
            h('div', { class: 'ccs-card__head' },
                h('h2', { class: 'ccs-card__title', id: 'runs-title-' + (compact ? 'c' : 'f') }, compact ? 'Recent copies' : 'Copy history'),
                compact ? h('button', { type: 'button', class: 'ccs-link', onclick: function () { go('migrate'); } }, 'Move files') : null),
            h('div', { class: 'ccs-card__body' }, body));
    }

    function runRow(r, compact) {
        var map = {
            queued: ['info', 'Waiting to start'], running: ['info', 'Copying'], stopping: ['warning', 'Stopping'], stopped: ['off', 'Stopped'],
            finished: ['on', 'Finished'], finished_with_errors: ['warning', 'Finished with errors'], failed: ['error', 'Failed']
        };
        var s = map[r.status] || ['off', r.status];
        var done = r.copied + r.skipped + r.failed;
        var active = ACTIVE_RUN.indexOf(r.status) !== -1;
        var bar = h('div', {
            class: 'ccs-bar' + (active && r.percent === null ? ' ccs-bar--indeterminate' : ''),
            role: 'progressbar', 'aria-valuemin': 0, 'aria-valuemax': 100, 'aria-valuenow': r.percent === null ? null : r.percent,
            'aria-label': 'Progress of run ' + r.id
        }, h('div', { class: 'ccs-bar__fill', style: 'width:' + (r.percent === null ? (active ? 35 : 100) : r.percent) + '%' }));

        var counts = num(r.copied) + (r.dry_run ? ' to copy' : ' copied') + ' · ' + num(r.skipped) + ' skipped' + (r.failed ? ' · ' + num(r.failed) + ' failed' : '') +
            (r.total !== null ? ' of ' + num(r.total) : '') + ' · ' + bytes(r.bytes);

        var failures = !compact && r.failures && r.failures.length ? h('details', { class: 'ccs-detail' },
            h('summary', null, 'Show ' + r.failures.length + ' failed file' + (r.failures.length === 1 ? '' : 's')),
            h('pre', null, r.failures.slice(0, 50).map(function (f) { return f.path + '\n  ' + f.error; }).join('\n'))) : null;

        return h('tr', null,
            h('td', { class: 'ccs-num' }, '#' + r.id),
            h('td', null, storageLabel(r.storage), h('div', { class: 'ccs-small ccs-muted' }, (r.direction === 'to-local' ? 'Back to this server' : 'To the cloud') + (r.dry_run ? ' · count only' : ''))),
            h('td', null, h('span', { class: 'ccs-pill ccs-pill--' + s[0] }, s[1]), r.message ? h('div', { class: 'ccs-small ccs-muted', style: 'margin-top:4px' }, r.message) : null),
            h('td', { style: 'min-width:220px' }, bar, h('div', { class: 'ccs-small ccs-muted', style: 'margin-top:6px' }, counts), failures),
            compact ? null : h('td', { class: 'ccs-num' }, when(r.started_at || r.created_at)),
            compact ? null : h('td', null, active && r.status !== 'stopping'
                ? h('button', { type: 'button', class: 'ccs-btn ccs-btn--sm ccs-btn--danger', onclick: function () { stopRun(r); } }, 'Stop')
                : (done && !active ? null : null))
        );
    }

    /* Activity */

    function viewActivity() {
        var entries = S.log || S.data.log || [];
        var levels = { info: 'info', warning: 'warning', error: 'error' };
        return h('section', { class: 'ccs-card', 'aria-labelledby': 'log-title' },
            h('div', { class: 'ccs-card__head' },
                h('h2', { class: 'ccs-card__title', id: 'log-title' }, 'Activity'),
                h('button', { type: 'button', class: 'ccs-btn ccs-btn--sm', onclick: loadLog }, 'Refresh')),
            h('div', { class: 'ccs-card__body' },
                h('p', { class: 'ccs-muted', style: 'margin-bottom:12px' }, 'Every settings change, test, switch and copy, with who did it. Credentials are never logged.'),
                entries.length ? h('div', { class: 'ccs-table-wrap' }, h('table', { class: 'ccs-table' },
                    h('thead', null, h('tr', null, h('th', { scope: 'col' }, 'When'), h('th', { scope: 'col' }, 'Who'), h('th', { scope: 'col' }, 'What'))),
                    h('tbody', null, entries.map(function (e) {
                        return h('tr', null,
                            h('td', { class: 'ccs-num' }, when(e.created_at)),
                            h('td', null, e.user_name || 'System'),
                            h('td', null, e.level !== 'info' ? h('span', { class: 'ccs-pill ccs-pill--' + (levels[e.level] || 'info'), style: 'margin-right:8px' }, e.level) : null, e.message));
                    })))) : h('p', { class: 'ccs-empty' }, 'Nothing has happened yet.')));
    }

    /* ---------- actions ---------- */

    function applyState(json) {
        var keepForm = S.form && S.view === 'setup';
        S.data = json;
        if (!keepForm) {
            S.form = null;
        }
        schedulePoll();
    }

    function load() {
        return api('GET', '/state').then(function (json) {
            S.data = json;
            var hash = (location.hash || '').replace('#', '');
            if (['overview', 'setup', 'migrate', 'activity'].indexOf(hash) !== -1) {
                S.view = hash;
            } else if (!isConfigured()) {
                S.view = 'overview';
            }
            render();
            schedulePoll();
        }, function (err) {
            main.removeAttribute('aria-busy');
            main.textContent = '';
            main.appendChild(callout('error', err.status === 403 ? 'You do not have access' : 'Cloud storage settings could not be loaded',
                h('p', null, err.status === 403 ? 'Ask an administrator for the "Cloud storage" permission.' : (err.message + (err.fix ? ' ' + err.fix : '')))));
        });
    }

    function runTest() {
        var errs = Object.assign(clientErrors(1), clientErrors(2));
        if (Object.keys(errs).length) {
            S.errors = errs;
            S.step = stepOfPath(Object.keys(errs)[0]);
            render();
            focusLater(fieldId(Object.keys(errs)[0]));
            return;
        }
        var key = formKey();
        S.testing = true;
        S.formError = null;
        render();
        api('POST', '/test', payload()).then(function (result) {
            S.test = result;
            S.testedKey = key;
        }, function (err) {
            S.test = null;
            handleFormError(err);
        }).then(function () {
            S.testing = false;
            render();
            focusLater('ccs-step-title');
        });
    }

    function handleFormError(err) {
        if (err && err.status === 422 && err.errors) {
            S.errors = err.errors;
            var first = Object.keys(err.errors)[0];
            S.step = stepOfPath(first);
            S.formError = { title: 'Some fields need attention', text: 'Check the highlighted fields.' };
            render();
            focusLater(fieldId(first));
            return;
        }
        if (err && err.status === 409 && err.test) {
            S.test = err.test;
            S.testedKey = formKey();
            S.step = 3;
            S.formError = { title: err.message, text: 'See which check failed below.' };
            render();
            return;
        }
        S.formError = { title: (err && err.message) || 'Something went wrong.', text: (err && err.fix) || 'Try again in a moment.' };
        render();
    }

    function save(switchOn) {
        var errs = Object.assign(clientErrors(1), clientErrors(2));
        if (Object.keys(errs).length) {
            handleFormError({ status: 422, errors: errs });
            return;
        }
        S.busy = 'save';
        render();
        api('POST', '/save', payload()).then(function (json) {
            S.data = json;
            resetForm();
            if (switchOn) {
                return api('POST', '/enable').then(function (en) {
                    S.data = en;
                    toast('Cloud storage is on. New files now go to ' + providerInfo(en.settings.provider).label + '.', 'success');
                });
            }
            toast('Settings saved.', 'success');
        }).then(function () {
            S.busy = null;
            S.form = null;
            go('overview');
            schedulePoll();
        }, function (err) {
            S.busy = null;
            if (switchOn && S.form && !S.form.bucket) {
                // Saved, but switching on failed: show the result on the overview.
                failure(err);
                go('overview');
                return;
            }
            handleFormError(err);
        });
    }

    function enableFlow() {
        var st = S.data.settings;
        confirmDialog({
            title: 'Switch on cloud storage?',
            body: [
                'Catlyn tests the connection first. If it passes, new ' + st.storages.map(storageLabel).join(', ').toLowerCase() + ' are written to ' + st.bucket + '.',
                st.readFallback ? 'Existing files stay on this server and keep working until you copy them.' : 'Read fallback is off, so files that are not copied yet will be missing.'
            ],
            confirm: 'Test and switch on'
        }).then(function (ok) {
            if (!ok) {
                return;
            }
            S.busy = 'enable';
            render();
            api('POST', '/enable').then(function (json) {
                S.busy = null;
                applyState(json);
                toast('Cloud storage is on.', 'success');
                render();
            }, function (err) {
                S.busy = null;
                if (err.status === 409 && err.test) {
                    resetForm();
                    S.test = err.test;
                    S.testedKey = formKey();
                    S.formError = { title: err.message, text: 'Fix the failing check, then test again.' };
                    go('setup', 3);
                    return;
                }
                failure(err);
                render();
            });
        });
    }

    function disableFlow() {
        confirmDialog({
            title: 'Switch off cloud storage?',
            body: [
                'New files will be written to this server again.',
                'Files that exist only in the cloud cannot be opened by Catlyn while it is off. Copy them back first under Move files → Back to this server.'
            ],
            confirm: 'Switch off',
            danger: true
        }).then(function (ok) {
            if (!ok) {
                return;
            }
            S.busy = 'disable';
            render();
            api('POST', '/disable').then(function (json) {
                S.busy = null;
                applyState(json);
                toast('Cloud storage is off.');
                render();
            }, function (err) {
                S.busy = null;
                failure(err);
                render();
            });
        });
    }

    function runHealth() {
        S.healthBusy = true;
        render();
        api('GET', '/health?live=1').then(function (json) {
            S.health = json;
        }, failure).then(function () {
            S.healthBusy = false;
            render();
        });
    }

    function startMigration() {
        var m = S.migrate;
        var target = storageLabel(m.storage).toLowerCase();
        var body = m.dryRun ? ['Catlyn counts the files and bytes without copying anything.'] : [
            m.direction === 'to-cloud'
                ? 'Catlyn copies ' + target + ' from this server to ' + S.data.settings.bucket + '. Originals stay on this server.'
                : 'Catlyn copies ' + target + ' from the cloud to this server. Files in the cloud are kept.',
            'It runs in the background. You can leave this page and stop it at any time.'
        ];
        confirmDialog({ title: m.dryRun ? 'Count ' + target + '?' : 'Copy ' + target + '?', body: body, confirm: m.dryRun ? 'Start count' : 'Start copying' }).then(function (ok) {
            if (!ok) {
                return;
            }
            S.busy = 'migrate';
            render();
            api('POST', '/migrations', { storage: m.storage, direction: m.direction, dryRun: m.dryRun }).then(function (json) {
                S.busy = null;
                S.data.runs = [json.run].concat((S.data.runs || []).filter(function (r) { return r.id !== json.run.id; }));
                toast('Copy started (run #' + json.run.id + ').', 'success');
                render();
                schedulePoll(1500);
            }, function (err) {
                S.busy = null;
                if (err.status === 422 && err.errors) {
                    toast(Object.keys(err.errors).map(function (k) { return err.errors[k]; }).join(' '), 'error');
                } else {
                    failure(err);
                }
                render();
            });
        });
    }

    function stopRun(r) {
        confirmDialog({
            title: 'Stop run #' + r.id + '?',
            body: ['Files copied so far stay where they are. Start the copy again later and finished files are skipped.'],
            confirm: 'Stop', danger: true
        }).then(function (ok) {
            if (!ok) {
                return;
            }
            api('POST', '/migrations/' + r.id + '/stop').then(function (json) {
                if (json.run) {
                    S.data.runs = S.data.runs.map(function (x) { return x.id === json.run.id ? json.run : x; });
                }
                toast(json.ok ? 'Stopping after the current file.' : 'This run has already ended.');
                render();
                schedulePoll(1500);
            }, failure);
        });
    }

    function loadLog() {
        api('GET', '/log?limit=100').then(function (json) {
            S.log = json.entries;
            if (S.view === 'activity') {
                render();
            }
        }, failure);
    }

    function schedulePoll(delay) {
        clearTimeout(S.pollTimer);
        var active = (S.data.runs || []).some(function (r) { return ACTIVE_RUN.indexOf(r.status) !== -1; });
        if (!active && !delay) {
            return;
        }
        S.pollTimer = setTimeout(function () {
            api('GET', '/migrations').then(function (json) {
                S.data.runs = json.runs;
                if (S.view === 'migrate' || S.view === 'overview') {
                    render();
                }
                schedulePoll();
            }, function () {
                schedulePoll(10000);
            });
        }, delay || 3000);
    }

    function copyText(text) {
        if (navigator.clipboard) {
            navigator.clipboard.writeText(text).then(function () { toast('Copied.'); }, function () { toast('Copy failed. Select the text instead.', 'error'); });
        }
    }

    /* ---------- tabs ---------- */

    var tabs = Array.prototype.slice.call(document.querySelectorAll('.ccs-tab'));
    tabs.forEach(function (tab, i) {
        tab.addEventListener('click', function () {
            if (!S.data) {
                return;
            }
            var view = tab.getAttribute('data-view');
            if (view === 'setup' && S.view !== 'setup') {
                resetForm();
                S.step = isConfigured() ? 1 : 0;
            }
            go(view);
        });
        tab.addEventListener('keydown', function (ev) {
            var dir = ev.key === 'ArrowRight' ? 1 : ev.key === 'ArrowLeft' ? -1 : 0;
            if (!dir) {
                return;
            }
            ev.preventDefault();
            var nextTab = tabs[(i + dir + tabs.length) % tabs.length];
            nextTab.focus();
            nextTab.click();
        });
    });

    window.addEventListener('beforeunload', function (ev) {
        if (S.view === 'setup' && S.form && S.data && formKey() !== JSON.stringify((function () {
            var base = clone(S.data.settings);
            Object.keys(SECRET_FIELDS).forEach(function (p) { SECRET_FIELDS[p].forEach(function (f) { delete base[p][f]; }); });
            delete base.enabled;
            return base;
        })())) {
            ev.preventDefault();
            ev.returnValue = '';
        }
    });

    load();
})();
