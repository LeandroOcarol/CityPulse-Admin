<?php

return [
    'demo_mode' => (bool) env('TOURIST_DENSITY_DEMO_MODE', false)
        && in_array(env('APP_ENV', 'production'), ['local', 'testing'], true),
];
