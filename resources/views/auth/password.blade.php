@extends('layouts.auth')
@section('title', 'Change your password')

@section('content')
    <section class="login-card" data-anim="fade-up">
        <div class="login-brand">
            <span class="brand-mark"><x-icon name="lock" /></span>
            <span>
                <strong>Change your password</strong>
                <small>Required before you continue</small>
            </span>
        </div>

        <p>Your administrator reset your password. Choose a new one (at least 10 characters) to continue.</p>

        @if ($errors->any())
            <div class="alert alert-danger login-error" role="alert">
                <x-icon name="alert" />
                <span>{{ $errors->first() }}</span>
            </div>
        @endif

        <form method="POST" action="{{ route('password.update') }}">
            @csrf
            @method('PUT')
            <label class="float-field">
                <input type="password" name="current_password" placeholder=" " autocomplete="current-password" required autofocus>
                <span>Current password</span>
            </label>
            <label class="float-field">
                <input type="password" name="password" placeholder=" " autocomplete="new-password" required minlength="10">
                <span>New password</span>
            </label>
            <label class="float-field">
                <input type="password" name="password_confirmation" placeholder=" " autocomplete="new-password" required minlength="10">
                <span>Repeat new password</span>
            </label>
            <button type="submit" class="primary-button">
                <span class="btn-label"><span>Save and continue</span><x-icon name="arrow-right" /></span>
                <span class="btn-loader" aria-hidden="true"><x-anim.plane-loader :size="26" /></span>
            </button>
        </form>

        <form method="POST" action="{{ route('logout') }}" class="login-foot">
            @csrf
            <button type="submit" class="text-link">Sign out instead</button>
        </form>
    </section>
@endsection
