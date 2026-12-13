<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>CityPulse | Admin Login</title>

    <link rel="stylesheet" href="/css/variables.css">
    <link rel="stylesheet" href="/css/base.css">
    <link rel="stylesheet" href="/css/components.css">
    <link rel="stylesheet" href="/css/pages/login.css">
</head>

<body class="login-page admin-login-page">

    <main class="login-wrapper">

        <section class="login-card">

            <!-- BRAND -->

            <div class="login-brand">

                <div class="login-logo-box">
                    <img
                        class="admin-login-logo"
                        src="{{ asset('images/citypulse-logo-symbol.png') }}"
                        alt="CityPulse logo"
                    >
                </div>

                <h1>CityPulse</h1>

                <div class="login-subtitle">Admin Portal</div>

            </div>

            <!-- ERROR MESSAGE -->

            @if ($errors->any())

                <div class="alert-error">
                    {{ $errors->first() }}
                </div>

            @endif


            <!-- LOGIN FORM -->

            <form
                id="adminLoginForm"
                method="POST"
                action="{{ route('admin.login.submit') }}"
            >

                @csrf


                <!-- EMAIL -->

                <div class="form-group">

                    <label
                        for="email"
                        class="form-label"
                    >
                        Email Address
                    </label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="form-control"
                        value="{{ old('email') }}"
                        placeholder="Enter email address"
                        autocomplete="email"
                        required
                        autofocus
                    >

                </div>


                <!-- PASSWORD -->

                <div class="form-group">

                    <label
                        for="password"
                        class="form-label"
                    >
                        Password
                    </label>

                    <div class="password-wrapper">

                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control"
                            placeholder="Enter password"
                            autocomplete="current-password"
                            required
                        >

                        <button
                            type="button"
                            id="togglePassword"
                            class="password-toggle"
                            aria-label="Show password"
                            title="Show password"
                        >
                            <svg class="password-toggle-icon" aria-hidden="true" viewBox="0 0 24 24" focusable="false">
                                <path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"></path>
                                <circle cx="12" cy="12" r="2.5"></circle>
                            </svg>
                        </button>

                    </div>

                </div>


                <!-- SIGN IN -->

                <button
                    type="submit"
                    class="login-button"
                >
                    Sign In
                </button>

            </form>


            <!-- SECURITY NOTICE -->

            <div class="security-note">Authorized administrators only.</div>

        </section>

    </main>


    <!-- Admin login presentation behavior -->

    <script>
        const passwordInput =
            document.getElementById('password');

        const togglePassword =
            document.getElementById('togglePassword');

        const loginForm =
            document.getElementById('adminLoginForm');

        const loginButton =
            loginForm.querySelector('.login-button');

        togglePassword.addEventListener('click', function () {

            const isHidden =
                passwordInput.type === 'password';

            passwordInput.type =
                isHidden ? 'text' : 'password';

            togglePassword.innerHTML = isHidden
                ? '<svg class="password-toggle-icon" aria-hidden="true" viewBox="0 0 24 24" focusable="false"><path d="m3 3 18 18"></path><path d="M10.6 6.2A10.8 10.8 0 0 1 12 6c6 0 9.5 6 9.5 6a17.7 17.7 0 0 1-3.1 3.8M6.2 6.2C3.8 7.8 2.5 12 2.5 12s3.5 6 9.5 6c1.2 0 2.3-.2 3.3-.6"></path><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"></path></svg>'
                : '<svg class="password-toggle-icon" aria-hidden="true" viewBox="0 0 24 24" focusable="false"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"></path><circle cx="12" cy="12" r="2.5"></circle></svg>';

            togglePassword.setAttribute(
                'aria-label',
                isHidden
                    ? 'Hide password'
                    : 'Show password'
            );

            togglePassword.setAttribute(
                'title',
                isHidden
                    ? 'Hide password'
                    : 'Show password'
            );

        });

        loginForm.addEventListener('submit', function () {
            if (!loginForm.checkValidity() || loginButton.disabled) {
                return;
            }

            loginButton.disabled = true;
            loginButton.setAttribute('aria-busy', 'true');
            loginButton.textContent = 'Signing in…';
        });
    </script>

</body>

</html>
