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
<body class="login-page">
<main class="login-wrapper"><section class="login-card">
    <div class="login-brand"><div class="login-logo-box"><div class="login-logo">C</div></div><h1>CityPulse</h1><div class="login-subtitle">CCPO Data Portal</div><div class="login-helper">Cebu City Police Office institutional access</div></div>
    <div class="login-divider"></div>
    @if ($errors->any())<div class="alert-error">{{ $errors->first() }}</div>@endif
    <form method="POST" action="{{ route('ccpo.login.submit') }}">
        @csrf
        <div class="form-group"><label for="email" class="form-label">Email Address</label><input type="email" id="email" name="email" class="form-control" value="{{ old('email') }}" autocomplete="email" required autofocus></div>
        <div class="form-group"><label for="password" class="form-label">Password</label><input type="password" id="password" name="password" class="form-control" autocomplete="current-password" required></div>
        <button type="submit" class="login-button">Sign In</button>
    </form>
    <div class="security-note">Authorized active CCPO accounts only. Uploaded files remain private and require administrative review.</div>
</section></main>
</body>
</html>
