<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'CCPO Portal | CityPulse')</title>
    <link rel="stylesheet" href="{{ asset('css/variables.css') }}"><link rel="stylesheet" href="{{ asset('css/base.css') }}"><link rel="stylesheet" href="{{ asset('css/components.css') }}"><link rel="stylesheet" href="{{ asset('css/layout.css') }}"><link rel="stylesheet" href="{{ asset('css/ccpo.css') }}">
</head>
<body class="ccpo-portal @yield('body-class')">
<div class="app-shell"><aside class="sidebar ccpo-sidebar" aria-label="CCPO navigation">
    <div class="sidebar-brand"><img class="brand-logo" src="{{ asset('images/citypulse-logo-symbol.png') }}" alt="CityPulse logo"><div><div class="brand-name">CityPulse</div><div class="brand-subtitle">CCPO Portal</div></div></div>
    <nav class="sidebar-menu">
        <a href="{{ route('ccpo.dashboard') }}" class="menu-item {{ request()->routeIs('ccpo.dashboard') ? 'active' : '' }}">Dashboard</a>
        <div class="menu-title">DATA SUBMISSIONS</div>
        <a href="{{ route('ccpo.submissions.index') }}" class="menu-item {{ request()->routeIs('ccpo.submissions.index') ? 'active' : '' }}">Submission History</a>
        <a href="{{ route('ccpo.submissions.create') }}" class="menu-item {{ request()->routeIs('ccpo.submissions.create') ? 'active' : '' }}">Dataset Management</a>
        <form method="POST" action="{{ route('ccpo.logout') }}">@csrf<button type="submit" class="menu-item logout-item">Logout</button></form>
    </nav>
</aside><main class="main-content"><header class="ccpo-topbar"><span>CCPO Data Portal</span><div class="ccpo-account"><span class="ccpo-account-avatar" aria-hidden="true">{{ collect([data_get(session('admin_user'), 'first_name'), data_get(session('admin_user'), 'last_name')])->filter()->map(fn ($name) => strtoupper(substr(trim($name), 0, 1)))->join('') ?: strtoupper(substr((string) data_get(session('admin_user'), 'email', 'U'), 0, 1)) }}</span><span class="ccpo-account-details"><strong>{{ trim(data_get(session('admin_user'), 'first_name', '').' '.data_get(session('admin_user'), 'last_name', '')) ?: data_get(session('admin_user'), 'email', 'Institutional User') }}</strong><small>Institutional User</small></span></div></header><div class="content">@yield('content')</div></main></div>
</body>
</html>
