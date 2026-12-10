<?php

return [
    // Keep the credential on the server. The model can be changed without editing code.
    'api_key' => env('GEMINI_API_KEY'),
    'model' => env('GEMINI_MODEL', 'gemini-flash-lite-latest'),

    // Short, approved descriptions for Monu. Keep these aligned with live role permissions.
    'role_faq' => [
        'admin' => [
            'en' => 'Admin oversees Vendigo operations, decides placement requests, arranges installation, manages machines, and assigns restock work.',
            'bn' => 'অ্যাডমিন ভেন্ডিগোর কাজ তদারকি করেন, মেশিন বসানোর আবেদন অনুমোদন বা বাতিল করেন, ইনস্টলেশন ঠিক করেন এবং মেশিন ও রিস্টক কাজ পরিচালনা করেন।',
        ],
        'operator' => [
            'en' => 'Operator handles daily operations: checks machines and stock, manages products and restock tasks, and assesses proposed sites. Final placement decisions belong to admin.',
            'bn' => 'অপারেটর প্রতিদিন মেশিন ও স্টক দেখেন, পণ্য ও রিস্টক কাজ পরিচালনা করেন এবং প্রস্তাবিত জায়গা যাচাই করেন। চূড়ান্ত অনুমোদন অ্যাডমিন দেন।',
        ],
        'replenisher' => [
            'en' => 'Replenisher follows assigned stops, refills products, records actual stock, and completes each restock checklist.',
            'bn' => 'রিপ্লেনিশার নির্ধারিত মেশিনে যান, পণ্য ভরেন, প্রকৃত স্টক লিখে রাখেন এবং প্রতিটি রিস্টক চেকলিস্ট সম্পন্ন করেন।',
        ],
        'user' => [
            'en' => 'A normal user can request a Vendigo-operated machine for a site and track their own application. Older customer accounts can also view Fleet Status.',
            'bn' => 'সাধারণ ব্যবহারকারী নিজের জায়গায় ভেন্ডিগো পরিচালিত মেশিনের আবেদন ও তার অগ্রগতি দেখতে পারেন। পুরোনো কাস্টমার অ্যাকাউন্টে Fleet Status-ও দেখা যায়।',
        ],
        'site_host' => [
            'en' => 'A site host proposes a location, submits a machine request, and tracks its review. If approved, Vendigo installs and operates the machine.',
            'bn' => 'সাইট হোস্ট জায়গার তথ্য দিয়ে মেশিনের আবেদন করেন এবং তার অগ্রগতি দেখেন। অনুমোদন পেলে ভেন্ডিগো মেশিন বসায় ও চালায়।',
        ],
    ],

    // Only live screens appear here. Each new feature updates this catalog, not the chatbot core.
    'links' => [
        'home' => ['label' => 'Home', 'route' => 'home', 'roles' => ['guest'], 'description' => 'Public explanation of requesting a Vendigo machine.'],
        'register' => ['label' => 'Create an account', 'route' => 'register', 'roles' => ['guest'], 'description' => 'Register as a site host to request a machine.'],
        'login' => ['label' => 'Sign in', 'route' => 'login', 'roles' => ['guest'], 'description' => 'Sign in to an existing account.'],
        'applications' => ['label' => 'My Applications', 'route' => 'applications.index', 'roles' => ['site_host', 'user'], 'description' => 'View and track your machine placement requests.'],
        'request_machine' => ['label' => 'Request a machine', 'route' => 'applications.create', 'roles' => ['site_host', 'user'], 'description' => 'Describe a site and choose Submit request to send it to Vendigo. Save draft keeps it private and out of the admin queue.'],
        'dashboard' => ['label' => 'Dashboard', 'route' => 'dashboard', 'roles' => ['admin', 'operator', 'replenisher', 'user'], 'description' => 'Role-specific home page and overview.'],
        'fleet' => ['label' => 'Fleet Status', 'route' => 'fleet.index', 'roles' => ['admin', 'operator', 'replenisher', 'user'], 'description' => 'Machine status, search, and status filters.'],
        'machines' => ['label' => 'Machines', 'route' => 'machines.index', 'roles' => ['admin', 'operator', 'replenisher'], 'description' => 'Find machines by code or location and filter active, awaiting activation, and deactivated records. Managers can edit details and map pins; admins can deactivate or reactivate machines.'],
        'stock_history' => ['label' => 'Machine stock history', 'route' => 'machines.index', 'roles' => ['admin', 'operator', 'replenisher'], 'description' => 'Open a machine, then select Stock history to see dated counts. Admins and operators can choose Update stock on the same page.'],
        'placement_requests' => ['label' => 'Placement Requests / Site Assessments', 'route' => 'placement.index', 'roles' => ['admin', 'operator'], 'description' => 'Admins decide placement and installation. Operators assess submitted sites and record visits.'],
        'products' => ['label' => 'Product Catalog', 'route' => 'products.index', 'roles' => ['admin', 'operator'], 'description' => 'Search and manage products.'],
        'stock_alerts' => ['label' => 'Stock & Alerts', 'route' => 'low-stock.index', 'roles' => ['admin', 'operator'], 'description' => 'Review low and empty item alerts, their history, and restock work. Admins set thresholds; operators can inspect thresholds and acknowledge alerts.'],
        'dispatch' => ['label' => 'Replenishment Board', 'route' => 'replenishments.index', 'roles' => ['admin', 'operator'], 'description' => 'Search automatic restock plans, review planned quantities, assign field workers, retry a still-low stop, and inspect history.'],
        'my_stops' => ['label' => 'My Stops', 'route' => 'field.stops', 'roles' => ['replenisher'], 'description' => 'Today, overdue, and upcoming assigned restock stops.'],
        'profile' => ['label' => 'My Profile', 'route' => 'profile.edit', 'roles' => ['admin', 'operator', 'replenisher', 'site_host', 'user'], 'description' => 'Edit your own account profile.'],
    ],
];
