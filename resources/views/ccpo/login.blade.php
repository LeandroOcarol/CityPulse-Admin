<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CityPulse | CCPO Portal Login</title>
    <link rel="stylesheet" href="{{ asset('css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('css/base.css') }}">
    <link rel="stylesheet" href="{{ asset('css/components.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pages/login.css') }}">
</head>
<body class="login-page ccpo-login-page">
<main class="login-wrapper">
    <section class="login-card">
        <div class="login-brand">
            <div class="login-logo-box">
                <img class="ccpo-login-logo" src="{{ asset('images/citypulse-logo-symbol.png') }}" alt="CityPulse logo">
            </div>
            <h1>CityPulse</h1>
            <div class="login-subtitle">CCPO Data Portal</div>
        </div>

        @if ($errors->any())
            <div class="alert-error">{{ $errors->first() }}</div>
        @endif

        <form id="ccpoLoginForm" method="POST" action="{{ route('ccpo.login.submit') }}">
            @csrf
            <div class="form-group">
                <label for="email" class="form-label">Email Address</label>
                <input type="email" id="email" name="email" class="form-control" value="{{ old('email') }}" placeholder="Enter your email address" autocomplete="email" required autofocus>
            </div>

            <div class="form-group">
                <label for="password" class="form-label">Password</label>
                <div class="password-wrapper">
                    <input type="password" id="password" name="password" class="form-control" placeholder="Enter your password" autocomplete="current-password" required>
                    <button type="button" id="ccpoTogglePassword" class="password-toggle" aria-label="Show password" title="Show password">
                        <svg class="password-toggle-icon" aria-hidden="true" viewBox="0 0 24 24" focusable="false">
                            <path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"></path>
                            <circle cx="12" cy="12" r="2.5"></circle>
                        </svg>
                    </button>
                </div>
            </div>

            <button type="submit" class="login-button">Sign In</button>
        </form>

        <div class="security-note">Authorized CCPO personnel only.</div>
    </section>
</main>

<script>
    const ccpoLoginForm = document.getElementById('ccpoLoginForm');
    const ccpoPasswordInput = document.getElementById('password');
    const ccpoTogglePassword = document.getElementById('ccpoTogglePassword');
    const ccpoLoginButton = ccpoLoginForm.querySelector('.login-button');

    ccpoTogglePassword.addEventListener('click', function () {
        const isHidden = ccpoPasswordInput.type === 'password';

        ccpoPasswordInput.type = isHidden ? 'text' : 'password';
        ccpoTogglePassword.innerHTML = isHidden
            ? '<svg class="password-toggle-icon" aria-hidden="true" viewBox="0 0 24 24" focusable="false"><path d="m3 3 18 18"></path><path d="M10.6 6.2A10.8 10.8 0 0 1 12 6c6 0 9.5 6 9.5 6a17.7 17.7 0 0 1-3.1 3.8M6.2 6.2C3.8 7.8 2.5 12 2.5 12s3.5 6 9.5 6c1.2 0 2.3-.2 3.3-.6"></path><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"></path></svg>'
            : '<svg class="password-toggle-icon" aria-hidden="true" viewBox="0 0 24 24" focusable="false"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"></path><circle cx="12" cy="12" r="2.5"></circle></svg>';

        ccpoTogglePassword.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        ccpoTogglePassword.setAttribute('title', isHidden ? 'Hide password' : 'Show password');
    });

    ccpoLoginForm.addEventListener('submit', function () {
        if (!ccpoLoginForm.checkValidity() || ccpoLoginButton.disabled) {
            return;
        }

        ccpoLoginButton.disabled = true;
        ccpoLoginButton.setAttribute('aria-busy', 'true');
        ccpoLoginButton.textContent = 'Signing in...';
    });
</script>
</body>
</html>
