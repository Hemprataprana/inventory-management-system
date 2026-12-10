@extends('layouts.guest')
@section('title', 'Register')

@section('content')
    <h5 class="mb-3">Store user registration</h5>
    <div id="formAlert" class="alert alert-danger d-none"></div>
    <div id="successBox" class="alert alert-success d-none"></div>

    <form id="registerForm" novalidate>
        <div class="mb-3">
            <label class="form-label">Full name</label>
            <input type="text" name="name" class="form-control">
            <div class="invalid-feedback"></div>
        </div>
        <div class="mb-3">
            <label class="form-label">Email</label>
            <input type="email" name="email" class="form-control">
            <div class="invalid-feedback"></div>
        </div>
        <div class="mb-3">
            <label class="form-label">Phone (optional)</label>
            <input type="text" name="phone" class="form-control">
            <div class="invalid-feedback"></div>
        </div>
        <div class="mb-3">
            <label class="form-label">Password</label>
            <input type="password" name="password" class="form-control">
            <div class="invalid-feedback"></div>
        </div>
        <div class="mb-3">
            <label class="form-label">Confirm password</label>
            <input type="password" name="password_confirmation" class="form-control">
            <div class="invalid-feedback"></div>
        </div>
        <button type="submit" class="btn btn-primary w-100">Register</button>
    </form>

    <p class="text-center mt-3 mb-0">Already registered? <a href="/login">Sign in</a></p>
@endsection

@push('scripts')
<script>
$(function () {
    $('#registerForm').on('submit', function (e) {
        e.preventDefault();
        const $f = $(this), $btn = $f.find('button[type=submit]');

        clearFieldErrors($f);
        $('#formAlert').addClass('d-none');
        $btn.prop('disabled', true).text('Registering...');

        api('POST', '/auth/register', {
            name: $f.find('[name=name]').val(),
            email: $f.find('[name=email]').val(),
            phone: $f.find('[name=phone]').val(),
            password: $f.find('[name=password]').val(),
            password_confirmation: $f.find('[name=password_confirmation]').val()
        })
        .done(function (res) {
            $f.addClass('d-none');
            $('#successBox').removeClass('d-none').text(res.message);
        })
        .fail(function (xhr) {
            if (xhr.status === 422) {
                showFieldErrors($f, xhr.responseJSON.errors);
            } else {
                $('#formAlert').removeClass('d-none').text(errorMessage(xhr));
            }
            $btn.prop('disabled', false).text('Register');
        });
    });
});
</script>
@endpush