<?php

// Show only screens that exist today. Future modules can join the correct role here.
return [
    'admin' => [
        ['route' => 'dashboard', 'match' => 'dashboard', 'label' => 'Overview', 'icon' => 'overview', 'active' => 'bg-lime-950'],
        ['route' => 'fleet.index', 'match' => 'fleet.*', 'label' => 'Fleet Status', 'icon' => 'fleet', 'active' => 'bg-orange-950'],
        ['route' => 'machines.index', 'match' => 'machines.*', 'label' => 'Machines', 'icon' => 'machine', 'active' => 'bg-orange-950'],
        ['route' => 'placement.index', 'match' => 'placement.*', 'label' => 'Placement Requests', 'icon' => 'machine', 'active' => 'bg-lime-950'],
        ['route' => 'products.index', 'match' => 'products.*', 'label' => 'Product Catalog', 'icon' => 'products', 'active' => 'bg-red-950'],
        ['route' => 'low-stock.index', 'match' => 'low-stock.*', 'label' => 'Stock & Alerts', 'icon' => 'alerts', 'active' => 'bg-purple-950'],
        ['route' => 'replenishments.index', 'match' => 'replenishments.*', 'label' => 'Replenishment', 'icon' => 'restock', 'active' => 'bg-pink-950'],
        ['route' => 'transactions.index', 'match' => 'transactions.*', 'label' => 'Legacy Purchases', 'icon' => 'transactions', 'active' => 'bg-yellow-950'],
    ],
    'operator' => [
        ['route' => 'dashboard', 'match' => 'dashboard', 'label' => 'Today', 'icon' => 'overview', 'active' => 'bg-lime-950'],
        ['route' => 'fleet.index', 'match' => 'fleet.*', 'label' => 'Fleet Status', 'icon' => 'fleet', 'active' => 'bg-orange-950'],
        ['route' => 'machines.index', 'match' => 'machines.*', 'label' => 'Machines', 'icon' => 'machine', 'active' => 'bg-orange-950'],
        ['route' => 'placement.index', 'match' => 'placement.*', 'label' => 'Placement Requests', 'icon' => 'machine', 'active' => 'bg-lime-950'],
        ['route' => 'products.index', 'match' => 'products.*', 'label' => 'Product Catalog', 'icon' => 'products', 'active' => 'bg-red-950'],
        ['route' => 'low-stock.index', 'match' => 'low-stock.*', 'label' => 'Stock & Alerts', 'icon' => 'alerts', 'active' => 'bg-purple-950'],
        ['route' => 'replenishments.index', 'match' => 'replenishments.*', 'label' => 'Dispatch & History', 'icon' => 'restock', 'active' => 'bg-pink-950'],
    ],
    'replenisher' => [
        ['route' => 'dashboard', 'match' => 'dashboard', 'label' => 'Today', 'icon' => 'overview', 'active' => 'bg-lime-950'],
        ['route' => 'field.stops', 'match' => 'field.*', 'label' => 'My Stops', 'icon' => 'restock', 'active' => 'bg-pink-950'],
        ['route' => 'fleet.index', 'match' => 'fleet.*', 'label' => 'Fleet Status', 'icon' => 'fleet', 'active' => 'bg-orange-950'],
    ],
    'user' => [
        ['route' => 'dashboard', 'match' => 'dashboard', 'label' => 'Account', 'icon' => 'overview', 'active' => 'bg-lime-950'],
        ['route' => 'applications.index', 'match' => 'applications.*', 'label' => 'My Applications', 'icon' => 'machine', 'active' => 'bg-lime-950'],
        ['route' => 'fleet.index', 'match' => 'fleet.*', 'label' => 'Fleet Status', 'icon' => 'fleet', 'active' => 'bg-orange-950'],
    ],
    'site_host' => [
        ['route' => 'applications.index', 'match' => 'applications.*', 'label' => 'My Applications', 'icon' => 'overview', 'active' => 'bg-lime-950'],
    ],
];
