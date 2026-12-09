<?php

return [
    // Keep the credential on the server. The model can be changed without editing code.
    'api_key' => env('GEMINI_API_KEY'),
    'model' => env('GEMINI_MODEL', 'gemini-flash-lite-latest'),

    // Only live screens appear here. Each new feature updates this catalog, not the chatbot core.
    'links' => [
        'home' => ['label' => 'Home', 'route' => 'home', 'roles' => ['guest'], 'description' => 'Public explanation of requesting a Vendigo machine.'],
        'register' => ['label' => 'Create an account', 'route' => 'register', 'roles' => ['guest'], 'description' => 'Register as a site host to request a machine.'],
        'login' => ['label' => 'Sign in', 'route' => 'login', 'roles' => ['guest'], 'description' => 'Sign in to an existing account.'],
        'applications' => ['label' => 'My Applications', 'route' => 'applications.index', 'roles' => ['site_host', 'user'], 'description' => 'View and track your machine placement requests.'],
        'request_machine' => ['label' => 'Request a machine', 'route' => 'applications.create', 'roles' => ['site_host', 'user'], 'description' => 'Describe a site and save a placement application.'],
        'dashboard' => ['label' => 'Dashboard', 'route' => 'dashboard', 'roles' => ['admin', 'operator', 'replenisher', 'user'], 'description' => 'Role-specific home page and overview.'],
        'fleet' => ['label' => 'Fleet Status', 'route' => 'fleet.index', 'roles' => ['admin', 'operator', 'replenisher', 'user'], 'description' => 'Machine status, search, and status filters.'],
        'machines' => ['label' => 'Machines', 'route' => 'machines.index', 'roles' => ['admin', 'operator', 'replenisher'], 'description' => 'Find vending machines and inspect their details.'],
        'placement_requests' => ['label' => 'Placement Requests', 'route' => 'placement.index', 'roles' => ['admin', 'operator'], 'description' => 'Review submitted site-host applications.'],
        'products' => ['label' => 'Product Catalog', 'route' => 'products.index', 'roles' => ['admin', 'operator'], 'description' => 'Search and manage products.'],
        'stock_alerts' => ['label' => 'Stock & Alerts', 'route' => 'low-stock.index', 'roles' => ['admin', 'operator'], 'description' => 'Review low-stock alerts and thresholds.'],
        'dispatch' => ['label' => 'Dispatch & History', 'route' => 'replenishments.index', 'roles' => ['admin', 'operator'], 'description' => 'Generate, assign, and review replenishment work.'],
        'my_stops' => ['label' => 'My Stops', 'route' => 'field.stops', 'roles' => ['replenisher'], 'description' => 'Today, overdue, and upcoming assigned restock stops.'],
        'profile' => ['label' => 'My Profile', 'route' => 'profile.edit', 'roles' => ['admin', 'operator', 'replenisher', 'site_host', 'user'], 'description' => 'Edit your own account profile.'],
    ],
];
