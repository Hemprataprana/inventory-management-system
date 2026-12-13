@extends('layouts.guest')
@section('title', 'Login')

@section('content')
    <h5 class="mb-3">Sign in</h5>
    <div id="flashAlert" class="alert alert-info d-none"></div>
    <div id="formAlert" class="alert alert-danger d-none"></div>

    <form id="loginForm" novalidate>
        <div class="mb-3">
            <label class="form-label">Email</label>
            <input type="email" name="email" class="form-control" autofocus>
            <div class="invalid-feedback"></div>
        </div>
        <div class="mb-3">
            <label class="form-label">Password</label>
            <input type="password" name="password" class="form-control">
            <div class="invalid-feedback"></div>
        </div>
        <button type="submit" class="btn btn-primary w-100">Sign in</button>
    </form>

    <p class="text-center mt-3 mb-0">New store user? <a href="/register">Register here</a></p>
@endsection

@push('scripts')
    <script>
        const flash = Auth.takeFlash();
        if (flash) $('#flashAlert').removeClass('d-none').text(flash);
        $(function () {
            // already logged in? go to the dashboard (the dashboard re-checks the token)
            if (Auth.token() && Auth.user()) {
                window.location.href = Auth.home(Auth.user().role);
                return;
            }

            $('#loginForm').on('submit', function (e) {
                e.preventDefault();
                const $f = $(this), $btn = $f.find('button[type=submit]');

                clearFieldErrors($f);
                $('#formAlert').addClass('d-none');
                $btn.prop('disabled', true).text('Signing in...');

                api('POST', '/auth/login', {
                    email: $f.find('[name=email]').val(),
                    password: $f.find('[name=password]').val()
                })
                    .done(function (res) {
                        Auth.save(res.access_token, res.user);
                        window.location.href = Auth.home(res.user.role);
                    })
                    .fail(function (xhr) {
                        if (xhr.status === 422) {
                            showFieldErrors($f, xhr.responseJSON.errors);
                        } else {
                            $('#formAlert').removeClass('d-none').text(errorMessage(xhr));
                        }
                        $btn.prop('disabled', false).text('Sign in');
                    });
            });
        });
    </script>
@endpush