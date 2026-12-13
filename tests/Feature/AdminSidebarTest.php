<?php

namespace Tests\Feature;

use Tests\TestCase;

class AdminSidebarTest extends TestCase
{
    public function test_sidebar_uses_requested_order_labels_and_secure_logout(): void
    {
        $html = view('admin.partials.sidebar')->render();

        $labels = [
            'Dashboard',
            'MANAGEMENT',
            'Tourist Accounts',
            'Tourist Spots',
            'Geofence Zones',
            'Incident Report',
            'Safety Alerts',
            'Ratings &amp; Feedback',
            'ANALYTICS',
            'Safety Heat Map',
            'Predictive Analytics',
            'Tourist Density Map',
            'Dataset Management',
            'Reports',
            'Logout',
        ];

        $previous = -1;
        foreach ($labels as $label) {
            $position = strpos($html, $label);
            self::assertNotFalse($position, $label . ' is missing from the sidebar.');
            self::assertGreaterThan($previous, $position, $label . ' is out of order.');
            $previous = $position;
        }

        foreach ($labels as $label) {
            self::assertSame(1, substr_count($html, $label), $label . ' must appear exactly once.');
        }

        self::assertStringContainsString('Admin Portal', $html);
        self::assertStringContainsString('images/citypulse-logo-symbol.png', $html);
        self::assertStringContainsString('method="POST"', $html);
        self::assertStringContainsString('class="logout-form"', $html);
        self::assertStringNotContainsString('SYSTEM', $html);
        self::assertStringNotContainsString('Settings', $html);
        self::assertStringContainsString('@csrf', file_get_contents(
            resource_path('views/admin/partials/sidebar.blade.php')
        ));
        self::assertStringNotContainsString('menu-item-icon', $html);
        self::assertStringNotContainsString('<svg', $html);
    }

    public function test_sidebar_keeps_existing_routes_and_nested_active_state(): void
    {
        $routeNames = [
            'admin.dashboard',
            'admin.tourist-accounts.index',
            'admin.tourist-spots.index',
            'admin.geofence-zones.index',
            'admin.incident-reports.index',
            'admin.safety-alerts.index',
            'admin.ratings-feedback.index',
            'admin.safety-heat-map.index',
            'admin.predictive-analytics.index',
            'admin.tourist-density-map.index',
            'admin.datasets.index',
            'admin.reports.index',
            'admin.logout',
        ];

        $html = view('admin.partials.sidebar')->render();

        foreach ($routeNames as $routeName) {
            self::assertStringContainsString(route($routeName), $html, $routeName . ' route changed.');
        }

        $request = request();
        $route = app('router')->getRoutes()->match(
            \Illuminate\Http\Request::create('/admin/tourist-spots/42/edit', 'GET')
        );
        $request->setRouteResolver(static fn () => $route);

        $activeHtml = view('admin.partials.sidebar')->render();

        self::assertMatchesRegularExpression(
            '/href="'.preg_quote(route('admin.tourist-spots.index'), '/').'"[^>]*class="[^"]*active/',
            $activeHtml
        );
    }

    public function test_sidebar_logout_styles_are_scoped_to_sidebar(): void
    {
        $css = file_get_contents(public_path('css/layout.css'));

        self::assertIsString($css);
        self::assertStringContainsString('.logout-item {', $css);
        self::assertStringContainsString('.sidebar-menu .logout-form {', $css);
        self::assertStringContainsString('border-top: 1px solid var(--border-gray);', $css);
        self::assertStringContainsString('color: #DC2626;', $css);
        self::assertStringContainsString('background: #FEF2F2;', $css);
    }
}
