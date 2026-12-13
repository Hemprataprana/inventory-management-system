<div class="row g-3">
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">My profile</div>
            <div class="card-body">
                <dl class="row mb-3">
                    <dt class="col-sm-4">Email</dt><dd class="col-sm-8" id="pEmail">-</dd>
                    <dt class="col-sm-4">Role</dt><dd class="col-sm-8" id="pRole">-</dd>
                    <dt class="col-sm-4">Store</dt><dd class="col-sm-8" id="pStore">-</dd>
                    <dt class="col-sm-4">Member since</dt><dd class="col-sm-8" id="pSince">-</dd>
                </dl>

                <form id="profileForm" novalidate>
                    <div class="mb-3">
                        <label class="form-label">Full name</label>
                        <input type="text" name="name" class="form-control" maxlength="255">
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Phone</label>
                        <input type="text" name="phone" class="form-control" maxlength="20">
                        <div class="invalid-feedback"></div>
                    </div>
                    <button type="submit" class="btn btn-primary">Save changes</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Change password</div>
            <div class="card-body">
                <form id="passwordForm" novalidate>
                    <div class="mb-3">
                        <label class="form-label">Current password</label>
                        <input type="password" name="current_password" class="form-control" autocomplete="current-password">
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">New password</label>
                        <input type="password" name="password" class="form-control" autocomplete="new-password">
                        <div class="form-text">At least 8 characters, different from the current one.</div>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Confirm new password</label>
                        <input type="password" name="password_confirmation" class="form-control" autocomplete="new-password">
                        <div class="invalid-feedback"></div>
                    </div>
                    <button type="submit" class="btn btn-warning">Change password</button>
                    <div class="small text-muted mt-2">You stay signed in here. Every other device is signed out.</div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold">Recent activity on my account</div>
            <ul class="list-group list-group-flush" id="activityList"></ul>
        </div>
    </div>
</div>

@push('scripts')
<script>
function loadActivity() {
    api('GET', '/profile/activity').done(function (res) {
        $('#activityList').html(res.data.length
            ? res.data.map(function (a) {
                const bad = /login_(failed|denied)/.test(a.action);
                return '<li class="list-group-item d-flex justify-content-between align-items-center">' +
                    '<span>' + (bad ? '<span class="badge bg-danger me-2">Alert</span>' : '') + esc(a.description) + '</span>' +
                    '<span class="small text-muted text-end">' + new Date(a.created_at).toLocaleString() +
                    '<br>IP ' + esc(a.ip_address || '-') + '</span></li>';
            }).join('')
            : '<li class="list-group-item text-muted">No activity yet.</li>');
    }).fail(showError);
}

Auth.guard('{{ $role }}', function (user) {
    $('#pEmail').text(user.email);
    $('#pRole').text(user.role.charAt(0).toUpperCase() + user.role.slice(1));
    $('#pStore').text(user.store ? user.store.name + ' (' + user.store.code + ')' : '-');
    $('#pSince').text(new Date(user.created_at).toLocaleDateString());
    $('#profileForm [name=name]').val(user.name);
    $('#profileForm [name=phone]').val(user.phone);

    loadActivity();

    $('#profileForm').on('submit', function (e) {
        e.preventDefault();
        const $f = $(this);
        clearFieldErrors($f);

        api('PUT', '/profile', { name: $f.find('[name=name]').val(), phone: $f.find('[name=phone]').val() })
            .done(function (res) {
                Auth.setUser(res.user);
                $('#navUserName').text(res.user.name);
                toast(res.message);
                loadActivity();
            })
            .fail(function (xhr) {
                if (xhr.status === 422 && xhr.responseJSON.errors) showFieldErrors($f, xhr.responseJSON.errors);
                else showError(xhr);
            });
    });

    $('#passwordForm').on('submit', function (e) {
        e.preventDefault();
        const $f = $(this);
        clearFieldErrors($f);

        const $btn = $f.find('button[type=submit]').prop('disabled', true);

        api('POST', '/profile/password', {
            current_password: $f.find('[name=current_password]').val(),
            password: $f.find('[name=password]').val(),
            password_confirmation: $f.find('[name=password_confirmation]').val()
        })
        .done(function (res) {
            Auth.save(res.access_token, res.user);    // the old token is no longer valid
            $f[0].reset();
            toast(res.message);
            loadActivity();
        })
        .fail(function (xhr) {
            if (xhr.status === 422 && xhr.responseJSON.errors) showFieldErrors($f, xhr.responseJSON.errors);
            else showError(xhr);
        })
        .always(function () { $btn.prop('disabled', false); });
    });
});
</script>
@endpush