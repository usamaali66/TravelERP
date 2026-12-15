@extends('layouts.auth')
@section('title', 'Sign in')

@section('content')
    <section @class(['login-card', 'is-wrong' => $errors->any()]) data-anim="fade-up" id="login-card">
        <div class="login-brand">
            <span class="brand-mark">
                @if (setting('company_logo'))
                    <img alt="" src="{{ asset('storage/'.setting('company_logo')) }}">
                @else
                    <x-icon name="globe-plane" />
                @endif
            </span>
            <span>
                <strong>{{ setting('company_name', 'Your Flight Hub Ltd') }}</strong>
                <small>Staff portal</small>
            </span>
        </div>

        <h1>Welcome back</h1>
        <p>Sign in to manage bookings, people and finance.</p>

        @if ($errors->any())
            <div class="alert alert-danger login-error" role="alert">
                <x-icon name="cloud" class="turbulence-icon" />
                <span>{{ $errors->first() }}</span>
            </div>
        @endif
        <div class="alert alert-danger login-error" role="alert" id="login-error" hidden>
            <x-icon name="cloud" class="turbulence-icon" />
            <span></span>
        </div>

        <form method="POST" action="{{ route('login.store') }}" id="login-form" novalidate data-no-guard data-no-bar>
            @csrf
            <label class="float-field">
                <input type="email" name="email" value="{{ old('email') }}" placeholder=" " autocomplete="username" required autofocus>
                <span>E-mail address</span>
            </label>
            <label class="float-field">
                <input type="password" name="password" placeholder=" " autocomplete="current-password" required>
                <span>Password</span>
            </label>

            <div class="login-meta">
                <label class="check-row">
                    <input type="checkbox" name="remember" value="1">
                    <span>Keep me signed in</span>
                </label>
            </div>

            <button type="submit" class="primary-button" id="login-button">
                <span class="btn-label"><span>Sign in</span><x-icon name="arrow-right" /></span>
                <span class="btn-loader" aria-hidden="true"><x-anim.plane-loader :size="26" /></span>
            </button>
        </form>

        <p class="login-foot">Accounts are created by your administrator. There is no self-registration.</p>
    </section>

@endsection

@push('scripts')
        <script>
            /* Sign-in: wrong password shakes the card; success turns the button into a plane that takes off, then redirects. */
            (function () {
                var form = document.getElementById('login-form');
                var card = document.getElementById('login-card');
                var button = document.getElementById('login-button');
                var errorBox = document.getElementById('login-error');
                if (!form || !window.fetch) { return; }

                function fail(message) {
                    button.classList.remove('is-submitting');
                    button.disabled = false;
                    document.querySelectorAll('.login-error').forEach(function (box) { box.hidden = true; });
                    errorBox.hidden = false;
                    errorBox.querySelector('span:last-child').textContent = message;
                    YF.anim.restart(card, 'is-wrong');
                    YF.anim.restart(errorBox.querySelector('.icon'), 'turbulence-icon');
                    form.querySelector('[name="password"]').value = '';
                    form.querySelector('[name="password"]').focus();
                }

                function takeOff(target) {
                    if (YF.anim.isOff()) { window.location.href = target; return; }
                    var rect = button.getBoundingClientRect();
                    var plane = document.createElement('span');
                    plane.className = 'takeoff-plane takeoff';
                    plane.innerHTML = YF.anim.planeSvg;
                    plane.style.left = (rect.left + rect.width / 2 - 23) + 'px';
                    plane.style.top = (rect.top + rect.height / 2 - 23) + 'px';
                    document.body.appendChild(plane);
                    button.style.transition = 'opacity 200ms, transform 300ms';
                    button.style.opacity = '0';
                    button.style.transform = 'scaleX(.2)';
                    card.style.transition = 'opacity 500ms ease 200ms';
                    card.style.opacity = '0';
                    setTimeout(function () { window.location.href = target; }, 700);
                }

                form.addEventListener('submit', function (e) {
                    e.preventDefault();
                    if (button.disabled) { return; }
                    button.classList.add('is-submitting');
                    button.disabled = true;
                    YF.anim.routeBar.start();

                    fetch(form.action, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: new FormData(form)
                    }).then(function (response) {
                        return response.json().catch(function () { return {}; }).then(function (data) {
                            YF.anim.routeBar.done();
                            if (response.ok && data.redirect) { takeOff(data.redirect); return; }
                            if (response.status === 419) { window.location.reload(); return; }
                            var errors = data.errors || {};
                            var first = Object.keys(errors)[0];
                            fail(first ? errors[first][0] : (data.message || 'Sign-in failed. Please try again.'));
                        });
                    }).catch(function () {
                        // Network problem: fall back to a normal form post.
                        form.removeEventListener('submit', arguments.callee);
                        HTMLFormElement.prototype.submit.call(form);
                    });
                });
            })();
        </script>
@endpush
