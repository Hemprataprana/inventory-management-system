/* Shared helpers for the Inventory System UI */
const API = "/api";

/* ---------- Auth and token handling ---------- */
const Auth = {
    token() {
        return localStorage.getItem("access_token");
    },

    user() {
        try {
            return JSON.parse(localStorage.getItem("user"));
        } catch (e) {
            return null;
        }
    },

    save(token, user) {
        localStorage.setItem("access_token", token);
        localStorage.setItem("user", JSON.stringify(user));
    },

    clear() {
        localStorage.removeItem("access_token");
        localStorage.removeItem("user");
    },

    home(role) {
        return role === "admin" ? "/admin/dashboard" : "/store/dashboard";
    },

    logoutLocal() {
        Auth.clear();
        window.location.href = "/login";
    },

    logout() {
        $.ajax({ url: API + "/auth/logout", method: "POST" }).always(
            Auth.logoutLocal,
        );
    },

    /* Runs on every panel page: verifies the token and the role, then shows the page */
    guard(role, onReady) {
        if (!Auth.token()) {
            Auth.logoutLocal();
            return;
        }

        api("GET", "/auth/me")
            .done(function (res) {
                const user = res.user;

                if (user.role !== role) {
                    window.location.href = Auth.home(user.role);
                    return;
                }

                localStorage.setItem("user", JSON.stringify(user));
                $("#navUserName").text(user.name);
                $("#appBody").removeClass("d-none");
                if (onReady) onReady(user);
            })
            .fail(function (xhr) {
                if (xhr.status === 401 || xhr.status === 403) {
                    Auth.logoutLocal();
                } else {
                    $("#appBody").removeClass("d-none");
                    toast("Cannot reach the server.", "danger");
                }
            });
    },
};

/* ---------- AJAX setup: JSON in, JSON out, token on every call ---------- */
$.ajaxSetup({
    dataType: "json",
    contentType: "application/json",
    beforeSend: function (xhr) {
        xhr.setRequestHeader("Accept", "application/json");
        const t = Auth.token();
        if (t) xhr.setRequestHeader("Authorization", "Bearer " + t);
    },
});

function api(method, path, data) {
    const opts = { url: API + path, method: method };
    if (data !== undefined) {
        opts.data = method === "GET" ? data : JSON.stringify(data);
    }
    return $.ajax(opts);
}
function apiForm(path, formData) {
    return $.ajax({
        url: API + path,
        method: "POST",
        data: formData,
        processData: false,
        contentType: false,
    });
}
function formatMoney(value) {
    return new Intl.NumberFormat("en-IN", {
        style: "currency",
        currency: "INR",
    }).format(Number(value) || 0);
}

/* ---------- Messages ---------- */
function toast(message, type) {
    type = type || "success";
    const $t = $(
        '<div class="toast align-items-center text-bg-' +
            type +
            ' border-0" role="alert">' +
            '<div class="d-flex">' +
            '<div class="toast-body"></div>' +
            '<button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>' +
            "</div>" +
            "</div>",
    );
    $t.find(".toast-body").text(message);
    $("#toastArea").append($t);
    $t[0].addEventListener("hidden.bs.toast", function () {
        $t.remove();
    });
    new bootstrap.Toast($t[0], { delay: 4000 }).show();
}

function errorMessage(xhr) {
    const r = xhr.responseJSON;
    if (r && r.errors) return Object.values(r.errors)[0][0];
    return (r && r.message) || "Something went wrong. Please try again.";
}

function showError(xhr) {
    if (xhr.status === 401) {
        Auth.logoutLocal();
        return;
    }
    const msg = errorMessage(xhr);
    if (xhr.status === 403 && /not active/i.test(msg)) {
        Auth.logoutLocal();
        return;
    }
    toast(msg, "danger");
}

/* ---------- Form helpers ---------- */
function clearFieldErrors($form) {
    $form.find(".is-invalid").removeClass("is-invalid");
    $form.find(".invalid-feedback").text("");
}

function showFieldErrors($form, errors) {
    $.each(errors || {}, function (field, msgs) {
        const $input = $form.find('[name="' + field + '"]');
        $input.addClass("is-invalid");
        $input.siblings(".invalid-feedback").text(msgs[0]);
    });
}

/* ---------- Small utilities ---------- */
function esc(value) {
    return String(value == null ? "" : value)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#39;");
}

function statusBadge(status) {
    const map = {
        pending: "warning text-dark",
        approved: "success",
        rejected: "danger",
        blocked: "dark",
    };
    return (
        '<span class="badge bg-' +
        (map[status] || "secondary") +
        '">' +
        esc(status) +
        "</span>"
    );
}

$(document).on("click", "#logoutBtn", Auth.logout);
/* ---------- File downloads (the token must travel with the request) ---------- */
function saveBlob(blob, filename) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(function () {
        URL.revokeObjectURL(url);
    }, 1000);
}

function downloadFile(path, params, fallbackName) {
    const qs = $.param(params || {});

    return fetch(API + path + (qs ? "?" + qs : ""), {
        headers: {
            Authorization: "Bearer " + Auth.token(),
            Accept: "application/json",
        },
    }).then(function (res) {
        if (!res.ok) {
            return res
                .json()
                .catch(function () {
                    return {};
                })
                .then(function (body) {
                    const err = new Error(
                        body.message || "Download failed. Please try again.",
                    );
                    err.status = res.status;
                    throw err;
                });
        }

        const disposition = res.headers.get("Content-Disposition") || "";
        const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition);
        const name = match ? decodeURIComponent(match[1]) : fallbackName;

        return res.blob().then(function (blob) {
            saveBlob(blob, name);
        });
    });
}

/* button helper: disables the button while the file is being prepared */
function exportFile(path, params, fallbackName, $btn) {
    if ($btn) $btn.prop("disabled", true);

    downloadFile(path, params, fallbackName)
        .catch(function (err) {
            if (err.status === 401) {
                Auth.logoutLocal();
                return;
            }
            toast(err.message, "danger");
        })
        .finally(function () {
            if ($btn) $btn.prop("disabled", false);
        });
}
