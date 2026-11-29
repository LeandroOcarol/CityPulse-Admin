<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >
    <title>@yield('title', 'CityPulse Admin')</title>

    <link rel="stylesheet" href="/css/variables.css">
    <link rel="stylesheet" href="/css/base.css">
    <link rel="stylesheet" href="/css/components.css">
    <link rel="stylesheet" href="/css/layout.css">

    @stack('styles')
</head>
<body class="@yield('body-class')">
    <a class="skip-link" href="#main-content">Skip to content</a>

    @include('admin.partials.sidebar')
    <div class="sidebar-overlay" data-sidebar-overlay aria-hidden="true"></div>

    <main class="main" id="main-content">
        @php
            /*
            |--------------------------------------------------------------------------
            | OPTIMIZED NOTIFICATION PRELOAD
            |--------------------------------------------------------------------------
            |
            | One database request retrieves recent notifications
            | and the total unread count.
            |
            | Stored notifications are available immediately
            | when the rendered page reaches the browser.
            |
            */

            $notificationUnreadCount = 0;
            $initialNotifications = [];
            $notificationLoadSuccessful = false;

            $currentAdmin = session('admin_user', []);
            $currentAdminId = data_get($currentAdmin, 'id');
            $currentAdminRole = strtolower(
                (string) data_get($currentAdmin, 'role', '')
            );

            if (
                is_string($currentAdminId) &&
                \Illuminate\Support\Str::isUuid($currentAdminId) &&
                $currentAdminRole === 'admin'
            ) {
                try {
                    $notificationRows =
                        \Illuminate\Support\Facades\DB::table(
                            'admin_notifications'
                        )
                        ->where('admin_id', $currentAdminId)
                        ->select([
                            'id',
                            'source_type',
                            'title',
                            'message',
                            'target_url',
                            'created_at',
                            'read_at',
                        ])
                        ->selectSub(
                            function ($query) use ($currentAdminId) {
                                $query
                                    ->from('admin_notifications')
                                    ->selectRaw('COUNT(*)')
                                    ->where(
                                        'admin_id',
                                        $currentAdminId
                                    )
                                    ->whereNull('read_at');
                            },
                            'unread_count'
                        )
                        ->orderByDesc('created_at')
                        ->orderByDesc('id')
                        ->limit(30)
                        ->get();

                    if ($notificationRows->isNotEmpty()) {
                        $notificationUnreadCount = (int)
                            $notificationRows->first()->unread_count;
                    }

                    $initialNotifications = $notificationRows
                        ->map(function ($notification) {
                            return [
                                'id' => $notification->id,
                                'type' => $notification->source_type,
                                'title' => $notification->title,
                                'message' => $notification->message,
                                'url' => $notification->target_url,
                                'created_at' =>
                                    \Illuminate\Support\Carbon::parse(
                                        $notification->created_at
                                    )->toIso8601String(),
                                'is_read' =>
                                    $notification->read_at !== null,
                            ];
                        })
                        ->values()
                        ->all();

                    $notificationLoadSuccessful = true;

                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning(
                        'CityPulse notification preload failed',
                        [
                            'exception' => $e->getMessage(),
                        ]
                    );
                }
            }
        @endphp

        @include(
            'admin.partials.topbar',
            [
                'notificationUnreadCount' =>
                    $notificationUnreadCount,

                'initialNotifications' =>
                    $initialNotifications,

                'notificationLoadSuccessful' =>
                    $notificationLoadSuccessful,
            ]
        )

        <div class="content">
            @yield('content')
        </div>
    </main>

    @stack('scripts')

    <script>
        (function () {
            const body = document.body;
            const toggle = document.querySelector('[data-sidebar-toggle]');
            const overlay = document.querySelector('[data-sidebar-overlay]');

            if (!toggle || !overlay) {
                return;
            }

            function setSidebarOpen(open) {
                body.classList.toggle('sidebar-open', open);
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            }

            toggle.addEventListener('click', function () {
                setSidebarOpen(!body.classList.contains('sidebar-open'));
            });

            overlay.addEventListener('click', function () {
                setSidebarOpen(false);
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    setSidebarOpen(false);
                }
            });

            document.querySelectorAll('.sidebar a, .sidebar button').forEach(function (item) {
                item.addEventListener('click', function () {
                    if (window.matchMedia('(max-width: 700px)').matches) {
                        setSidebarOpen(false);
                    }
                });
            });
        })();
    </script>
</body>
</html>
