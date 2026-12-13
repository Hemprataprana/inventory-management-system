/* Shared helpers for the Inventory System UI */
const API = '/api';
const SESSION_EXPIRED = 'Your session has expired. Please sign in again.';

/* ---------- Auth and token handling ---------- */
const Auth = {
    token() { return localStorage.getItem('access_token'); },

    user() {
        try { return JSON.parse(localStorage.getItem('user')); } catch (e) { return null; }
    },

    save(token, user) {
        localStorage.setItem('access_token', token);
        localStorage.setItem('user', JSON.stringify(user));
    },

    setUser(user) { localStorage.setItem('user', JSON.stringify(user)); },

    clear() {
        localStorage.removeItem('access_token');
        localStorage.removeItem('user');
        localStorage.removeItem('token_refreshed_at');
    },

    home(role) { return role === 'admin' ? '/admin/dashboard' : '/store/dashboard'; },

    /* the token's own expiry time (milliseconds), read from its payload */
    expiresAt() {
        const t = Auth.token();
        if (!t) return 0;
        try {
            const payload = JSON.parse(atob(t.split('.')[1].replace(/-/g, '+').replace(/_/g, '/')));
            return payload.exp ? payload.exp * 1000 : 0;
        } catch (e) { return 0; }
    },

    flash(message) { sessionStorage.setItem('flash', message); },

    takeFlash() {
        const m = sessionStorage.getItem('flash');
        sessionStorage.removeItem('flash');
        return m;
    },

    logoutLocal(message) {
        Auth.clear();
        if (message) Auth.flash(message);
        window.location.href = '/login';
    },

    logout() {
        $.ajax({ url: API + '/auth/logout', method: 'POST' }).always(function () {
            Auth.logoutLocal('You have been signed out.');
        });
    },

    /* Runs on every panel page: verifies the token and the role, then shows the page */
    guard(role, onReady) {
        if (!Auth.token()) { Auth.logoutLocal(); return; }

        api('GET', '/auth/me')
            .done(function (res) {
                const user = res.user;

                if (user.role !== role) {
                    window.location.href = Auth.home(user.role);
                    return;
                }

                Auth.setUser(user);
                $('#navUserName').text(user.name);
                $('#appBody').removeClass('d-none');
                Session.start();
                if (onReady) onReady(user);
            })
            .fail(function (xhr) {
                if (xhr.status === 401 || xhr.status === 403) {
                    Auth.logoutLocal(sessionMessage(xhr));
                } else {
                    $('#appBody').removeClass('d-none');
                    toast('Cannot reach the server.', 'danger');
                }
            });
    }
};

/* ---------- Session: refresh while active, warn before the end ---------- */
const Session = {
    IDLE_MS: 30 * 60 * 1000,          // no activity for this long: the session is allowed to run out
    REFRESH_WHEN_MS: 10 * 60 * 1000,  // refresh when this much time is left and the user is active
    WARN_WHEN_MS: 2 * 60 * 1000,      // show the "stay signed in" banner when this little is left
    CHECK_MS: 30 * 1000,
    started: false,
    lastTouch: 0,

    touch() {
        const now = Date.now();
        if (now - Session.lastTouch > 15000) {
            Session.lastTouch = now;
            localStorage.setItem('last_activity', String(now));   // shared by all tabs
        }
    },

    lastActivity() {
        return parseInt(localStorage.getItem('last_activity'), 10) || Date.now();
    },

    start() {
        if (Session.started) return;
        Session.started = true;

        Session.touch();
        $(document).on('mousemove keydown click scroll touchstart', Session.touch);

        // browsers slow down timers in background tabs, so check again when the tab comes back
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) Session.tick();
        });

        // signed out in another tab: follow it
        window.addEventListener('storage', function (e) {
            if (e.key === 'access_token' && !e.newValue) window.location.href = '/login';
        });

        setInterval(Session.tick, Session.CHECK_MS);
        Session.tick();
    },

    tick() {
        const exp = Auth.expiresAt();
        if (!exp) return;

        const remaining = exp - Date.now();

        if (remaining <= 0) {
            Auth.logoutLocal(SESSION_EXPIRED);
            return;
        }

        const active = (Date.now() - Session.lastActivity()) <= Session.IDLE_MS;

        if (remaining <= Session.REFRESH_WHEN_MS && active) {
            Session.refresh();
        } else if (remaining <= Session.WARN_WHEN_MS) {
            Session.showWarning(remaining);
        } else {
            Session.hideWarning();
        }
    },

    refresh() {
        // another tab may have refreshed a moment ago: the new token is already in storage
        const last = parseInt(localStorage.getItem('token_refreshed_at'), 10) || 0;
        if (Date.now() - last < 30000) return;
        localStorage.setItem('token_refreshed_at', String(Date.now()));

        return api('POST', '/auth/refresh')
            .done(function (res) {
                Auth.save(res.access_token, res.user);
                Session.hideWarning();
            })
            .fail(function (xhr) {
                if (xhr.status === 401 || xhr.status === 403) Auth.logoutLocal(sessionMessage(xhr));
            });
    },

    showWarning(remaining) {
        let $b = $('#sessionWarning');

        if (!$b.length) {
            $b = $('<div id="sessionWarning" class="alert alert-warning shadow session-warning">' +
                '<span class="msg"></span> <button type="button" class="btn btn-sm btn-dark ms-2">Stay signed in</button></div>')
                .appendTo('body');

            $b.find('button').on('click', function () {
                localStorage.removeItem('token_refreshed_at');
                Session.refresh();
            });
        }

        $b.find('.msg').text('Your session ends in ' + Math.max(1, Math.ceil(remaining / 60000)) + ' min.');
    },

    hideWarning() { $('#sessionWarning').remove(); }
};

/* ---------- AJAX setup: JSON in, JSON out, token on every call ---------- */
$.ajaxSetup({
    dataType: 'json',
    contentType: 'application/json',
    beforeSend: function (xhr) {
        xhr.setRequestHeader('Accept', 'application/json');
        const t = Auth.token();
        if (t) xhr.setRequestHeader('Authorization', 'Bearer ' + t);
    }
});

function api(method, path, data) {
    const opts = { url: API + path, method: method };
    if (data !== undefined) {
        opts.data = (method === 'GET') ? data : JSON.stringify(data);
    }
    return $.ajax(opts);
}

/* multipart upload (files). Updates use POST + _method=PUT, because PHP doesn't read multipart PUT bodies */
function apiForm(path, formData) {
    return $.ajax({
        url: API + path,
        method: 'POST',
        data: formData,
        processData: false,
        contentType: false
    });
}

function formatMoney(value) {
    return new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' }).format(Number(value) || 0);
}

/* ---------- Messages ---------- */
function toast(message, type) {
    type = type || 'success';
    const $t = $(
        '<div class="toast align-items-center text-bg-' + type + ' border-0" role="alert">' +
            '<div class="d-flex">' +
                '<div class="toast-body"></div>' +
                '<button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>' +
            '</div>' +
        '</div>'
    );
    $t.find('.toast-body').text(message);
    $('#toastArea').append($t);
    $t[0].addEventListener('hidden.bs.toast', function () { $t.remove(); });
    new bootstrap.Toast($t[0], { delay: 4000 }).show();
}

function errorMessage(xhr) {
    const r = xhr.responseJSON;
    if (r && r.errors) return Object.values(r.errors)[0][0];
    return (r && r.message) || 'Something went wrong. Please try again.';
}

/* what to tell the user on the login page after being signed out by the server */
function sessionMessage(xhr) {
    const msg = errorMessage(xhr);
    return /no longer valid|not active/i.test(msg) ? msg : SESSION_EXPIRED;
}

function showError(xhr) {
    if (xhr.status === 401) { Auth.logoutLocal(sessionMessage(xhr)); return; }

    const msg = errorMessage(xhr);
    if (xhr.status === 403 && /not active/i.test(msg)) { Auth.logoutLocal(msg); return; }

    toast(msg, 'danger');
}

/* ---------- Form helpers ---------- */
function clearFieldErrors($form) {
    $form.find('.is-invalid').removeClass('is-invalid');
    $form.find('.invalid-feedback').text('');
}

function showFieldErrors($form, errors) {
    $.each(errors || {}, function (field, msgs) {
        const $input = $form.find('[name="' + field + '"]');
        $input.addClass('is-invalid');
        $input.siblings('.invalid-feedback').text(msgs[0]);
    });
}

/* ---------- Small utilities ---------- */
function esc(value) {
    return String(value == null ? '' : value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function statusBadge(status) {
    const map = { pending: 'warning text-dark', approved: 'success', rejected: 'danger', blocked: 'dark' };
    return '<span class="badge bg-' + (map[status] || 'secondary') + '">' + esc(status) + '</span>';
}

/* ---------- File downloads (the token must travel with the request) ---------- */
function saveBlob(blob, filename) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
}

function downloadFile(path, params, fallbackName) {
    const qs = $.param(params || {});

    return fetch(API + path + (qs ? '?' + qs : ''), {
        headers: { 'Authorization': 'Bearer ' + Auth.token(), 'Accept': 'application/json' }
    }).then(function (res) {
        if (!res.ok) {
            return res.json().catch(function () { return {}; }).then(function (body) {
                const err = new Error(body.message || 'Download failed. Please try again.');
                err.status = res.status;
                throw err;
            });
        }

        const disposition = res.headers.get('Content-Disposition') || '';
        const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition);
        const name = match ? decodeURIComponent(match[1]) : fallbackName;

        return res.blob().then(function (blob) { saveBlob(blob, name); });
    });
}

function exportFile(path, params, fallbackName, $btn) {
    if ($btn) $btn.prop('disabled', true);

    downloadFile(path, params, fallbackName)
        .catch(function (err) {
            if (err.status === 401) { Auth.logoutLocal(SESSION_EXPIRED); return; }
            toast(err.message, 'danger');
        })
        .finally(function () { if ($btn) $btn.prop('disabled', false); });
}

$(document).on('click', '#logoutBtn', function () { Auth.logout(); });