<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Admin') | Auran Jewellery</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/admin/admin.css') }}">
    <style>
        .admin-content nav[role="navigation"] {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 5px;
            margin: 18px 0;
            font-size: 12px
        }

        .admin-content nav[role="navigation"] svg {
            width: 16px !important;
            height: 16px !important;
            max-width: 16px;
            max-height: 16px;
            display: inline-block;
            vertical-align: middle
        }

        .admin-content nav[role="navigation"] a,
        .admin-content nav[role="navigation"] span {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 34px;
            min-height: 34px;
            padding: 7px 10px;
            border: 1px solid #eee7e0;
            border-radius: 7px;
            background: #fff;
            color: #655a54;
            text-decoration: none
        }

        .admin-content nav[role="navigation"] [aria-current="page"] span {
            background: #282321;
            color: #fff;
            border-color: #282321
        }

        .admin-content nav[role="navigation"] [aria-disabled="true"] span {
            color: #b9b0aa;
            background: #faf9f8
        }

        .sidebar-group {
            margin: 2px 0
        }

        .sidebar-parent {
            width: 100%;
            display: flex;
            align-items: center;
            text-align: left;
            border: 0;
            cursor: pointer;
            font: inherit;
            background: transparent;
            color: #c9c1ba
        }

        .sidebar-parent:hover {
            background: #302a28;
            color: #fff
        }

        .sidebar-parent.active {
            background: #3a3331;
            color: #fff
        }

        .sidebar-parent:focus-visible {
            outline: 2px solid #c9a29d;
            outline-offset: 2px
        }

        .sidebar-parent .submenu-chevron {
            color: inherit
        }

        .sidebar-parent .submenu-chevron {
            margin-left: auto;
            font-size: 15px;
            transition: transform .2s
        }

        .sidebar-group.expanded .submenu-chevron {
            transform: rotate(180deg)
        }

        .sidebar-submenu {
            display: none;
            padding: 3px 0 8px 0
        }

        .sidebar-group.expanded .sidebar-submenu {
            display: grid;
            gap: 3px
        }

        .sidebar-submenu a {
            display: block;
            padding: 9px 10px;
            border-left: 2px solid transparent;
            color: #bcb2aa;
            font-size: 11px;
            text-decoration: none;
            border-radius: 0 6px 6px 0;
            transition: background .15s, color .15s, border-color .15s
        }

        .sidebar-submenu a:hover {
            color: #fff;
            background: #302a28
        }

        .sidebar-submenu a.current {
            color: #fff;
            background: #403633;
            border-left-color: #c9a29d;
            font-weight: 600
        }

        .sidebar-submenu a:focus-visible,
        .sidebar-parent:focus-visible {
            outline: 2px solid #c9a29d;
            outline-offset: 2px
        }

        @media(max-width:700px) {
            .sidebar-submenu {
                padding-left: 40px
            }
        }
    </style>
    @stack('styles')
</head>

<body class="admin-body">
    <div class="admin-shell">
        <aside class="admin-sidebar" id="adminSidebar">
            <a class="admin-brand" href="{{ route('admin.dashboard') }}">
                <span class="brand-mark">A</span>
                <span><strong>AURAN</strong><small>JEWELLERY ADMIN</small></span>
            </a>
            <div class="sidebar-label">WORKSPACE</div>
            <a class="sidebar-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}"
                href="{{ route('admin.dashboard') }}"><span>▦</span> Dashboard</a>
            <div class="sidebar-label">MANAGEMENT</div>
            <div class="sidebar-group {{ request()->routeIs('admin.products.*') ? 'expanded' : '' }}"
                id="productsSidebarGroup">
                <button class="sidebar-link sidebar-parent {{ request()->routeIs('admin.products.*') ? 'active' : '' }}"
                    type="button" id="productsSidebarToggle"
                    aria-expanded="{{ request()->routeIs('admin.products.*') ? 'true' : 'false' }}"
                    aria-controls="productsSidebarSubmenu">
                    <span>◇</span> Products <span class="submenu-chevron">⌄</span>
                </button>
                <div class="sidebar-submenu" id="productsSidebarSubmenu">
                    <a href="{{ route('admin.products.index') }}" data-section="product-list"
                        class="{{ request()->routeIs('admin.products.index') ? 'current' : '' }}"
                        {{ request()->routeIs('admin.products.index') ? 'aria-current=page' : '' }}>Product List</a>
                    <a href="{{ route('admin.products.browse') }}" data-section="category-browser"
                        class="{{ request()->routeIs('admin.products.browse') ? 'current' : '' }}"
                        {{ request()->routeIs('admin.products.browse') ? 'aria-current=page' : '' }}>Browse by
                        Category</a>
                    <a href="{{ route('admin.products.create') }}" data-section="add-product"
                        class="{{ request()->routeIs('admin.products.create') ? 'current' : '' }}"
                        {{ request()->routeIs('admin.products.create') ? 'aria-current=page' : '' }}>Add Product</a>
                </div>
            </div>

            <div class="sidebar-group {{ request()->routeIs('admin.categories.*', 'admin.subcategories.*', 'admin.child-categories.*') ? 'expanded' : '' }}"
                id="categoriesSidebarGroup">
                <button
                    class="sidebar-link sidebar-parent {{ request()->routeIs('admin.categories.*', 'admin.subcategories.*', 'admin.child-categories.*') ? 'active' : '' }}"
                    type="button" id="categoriesSidebarToggle"
                    aria-expanded="{{ request()->routeIs('admin.categories.*', 'admin.subcategories.*', 'admin.child-categories.*') ? 'true' : 'false' }}"
                    aria-controls="categoriesSidebarSubmenu">
                    <span>▤</span> Categories <span class="submenu-chevron">⌄</span>
                </button>
                <div class="sidebar-submenu" id="categoriesSidebarSubmenu">
                    <a href="{{ route('admin.categories.index') }}" data-section="main-categories"
                        class="{{ request()->routeIs('admin.categories.index') ? 'current' : '' }}"
                        {{ request()->routeIs('admin.categories.index') ? 'aria-current=page' : '' }}>Main
                        Categories</a>
                    <a href="{{ route('admin.subcategories.index') }}" data-section="subcategories"
                        class="{{ request()->routeIs('admin.subcategories.*') ? 'current' : '' }}"
                        {{ request()->routeIs('admin.subcategories.*') ? 'aria-current=page' : '' }}>Subcategories</a>
                    <a href="{{ route('admin.child-categories.index') }}" data-section="child-categories"
                        class="{{ request()->routeIs('admin.child-categories.*') ? 'current' : '' }}"
                        {{ request()->routeIs('admin.child-categories.*') ? 'aria-current=page' : '' }}>Child
                        Categories</a>
                </div>
            </div>
            <div class="sidebar-group {{ request()->routeIs('admin.inventory.*') ? 'expanded' : '' }}"
                id="inventorySidebarGroup">
                <button
                    class="sidebar-link sidebar-parent {{ request()->routeIs('admin.inventory.*') ? 'active' : '' }}"
                    type="button" id="inventorySidebarToggle"
                    aria-expanded="{{ request()->routeIs('admin.inventory.*') ? 'true' : 'false' }}"
                    aria-controls="inventorySidebarSubmenu">
                    <span>▣</span> Inventory <span class="submenu-chevron">⌄</span>
                </button>
                <div class="sidebar-submenu" id="inventorySidebarSubmenu">
                    <a href="{{ route('admin.inventory.index') }}"
                        class="{{ request()->routeIs('admin.inventory.index') && !request('stock') ? 'current' : '' }}">Inventory
                        Overview / All Stock</a>
                    <a href="{{ route('admin.inventory.index', ['stock' => 'low']) }}"
                        class="{{ request('stock') === 'low' ? 'current' : '' }}">Low Stock</a>
                    <a href="{{ route('admin.inventory.index', ['stock' => 'out']) }}"
                        class="{{ request('stock') === 'out' ? 'current' : '' }}">Out of Stock</a>
                    <a href="{{ route('admin.inventory.history') }}"
                        class="{{ request()->routeIs('admin.inventory.history') ? 'current' : '' }}"
                        {{ request()->routeIs('admin.inventory.history') ? 'aria-current=page' : '' }}>Stock
                        History</a>
                </div>
            </div>
            <div class="sidebar-group {{ request()->routeIs('admin.orders.*') ? 'expanded' : '' }}"
                id="ordersSidebarGroup">
                <button class="sidebar-link sidebar-parent {{ request()->routeIs('admin.orders.*') ? 'active' : '' }}"
                    type="button" id="ordersSidebarToggle"
                    aria-expanded="{{ request()->routeIs('admin.orders.*') ? 'true' : 'false' }}"
                    aria-controls="ordersSidebarSubmenu">
                    <span>▧</span> Orders <span class="submenu-chevron">⌄</span>
                </button>
                <div class="sidebar-submenu" id="ordersSidebarSubmenu">
                    <a href="{{ route('admin.orders.index') }}"
                        class="{{ request()->routeIs('admin.orders.index') && !request('status') ? 'current' : '' }}">All
                        Orders</a>
                    <a href="{{ route('admin.orders.index', ['status' => '1']) }}"
                        class="{{ request('status') === '1' ? 'current' : '' }}">Pending / Placed</a>
                    <a href="{{ route('admin.orders.index', ['status' => '2']) }}">Accepted</a>
                    <a href="{{ route('admin.orders.index', ['status' => '3']) }}">Processing / Shipped</a>
                    <a href="{{ route('admin.orders.index', ['status' => '4']) }}">Delivered</a>
                    <a href="{{ route('admin.orders.index', ['status' => 'cancelled']) }}"
                        class="{{ request('status') === 'cancelled' ? 'current' : '' }}">Cancelled</a>
                </div>
            </div>
            <div class="sidebar-group {{ request()->routeIs('admin.customers.*') ? 'expanded' : '' }}"
                id="customersSidebarGroup">
                <button
                    class="sidebar-link sidebar-parent {{ request()->routeIs('admin.customers.*') ? 'active' : '' }}"
                    type="button" id="customersSidebarToggle"
                    aria-expanded="{{ request()->routeIs('admin.customers.*') ? 'true' : 'false' }}"
                    aria-controls="customersSidebarSubmenu">
                    <span>♙</span> Customers <span class="submenu-chevron">⌄</span>
                </button>
                <div class="sidebar-submenu" id="customersSidebarSubmenu">
                    <a href="{{ route('admin.customers.index') }}"
                        class="{{ request()->routeIs('admin.customers.index') && !request('status') ? 'current' : '' }}">All
                        Customers</a>
                    <a href="{{ route('admin.customers.index', ['status' => 'active']) }}"
                        class="{{ request('status') === 'active' ? 'current' : '' }}">Verified Customers</a>
                    <a href="{{ route('admin.customers.index', ['status' => 'pending']) }}"
                        class="{{ request('status') === 'pending' ? 'current' : '' }}">Pending Verification</a>
                </div>
            </div>
            <div class="sidebar-label">OVERVIEW MANAGEMENT</div>
            @if (auth('admin')->user()->hasPermission('categories.manage'))
                <a class="sidebar-link {{ request()->routeIs('admin.menu.*') ? 'active' : '' }}"
                    href="{{ route('admin.menu.index') }}"><span>☷</span> Menu Management</a>
            @endif
            <a class="sidebar-link {{ request()->routeIs('admin.homepage-banners.*') ? 'active' : '' }}"
                href="{{ route('admin.homepage-banners.index') }}"><span>▧</span> Banner &amp; Sliders</a>
            @if (auth('admin')->user()->hasPermission('products.manage'))
                <a class="sidebar-link {{ request()->routeIs('admin.homepage-sections.*') ? 'active' : '' }}"
                    href="{{ route('admin.homepage-sections.index') }}"><span>▤</span> Homepage Sections</a>
            @endif
            @if (auth('admin')->user()->hasPermission('products.manage'))
                <a class="sidebar-link {{ request()->routeIs('admin.featured-collections.*') ? 'active' : '' }}"
                    href="{{ route('admin.featured-collections.index') }}"><span>▦</span> Featured Collections</a>
            @endif
            @if (auth('admin')->user()->hasPermission('coupons.manage'))
                <a class="sidebar-link {{ request()->routeIs('admin.coupons.*') ? 'active' : '' }}"
                    href="{{ route('admin.coupons.index') }}"><span>％</span> Coupons</a>
            @endif
            @if (auth('admin')->user()->hasPermission('products.manage'))
                <a class="sidebar-link {{ request()->routeIs('admin.reviews.*') ? 'active' : '' }}"
                    href="{{ route('admin.reviews.index') }}"><span>☆</span> Product Reviews</a>
            @endif
            @if (auth('admin')->user()->hasPermission('orders.view'))
                <a class="sidebar-link {{ request()->routeIs('admin.abandoned-carts.*') ? 'active' : '' }}"
                    href="{{ route('admin.abandoned-carts.index') }}"><span>🛒</span> Abandoned Carts</a>
            @endif
            {{-- <div class="sidebar-label">BUSINESS</div> --}}
            {{-- <div class="sidebar-link disabled"><span>◷</span> Reports <small>Coming next</small></div> --}}
            {{-- <div class="sidebar-link disabled"><span>⚙</span> Settings <small>Coming next</small></div> --}}
            <div class="sidebar-bottom">
                <div class="sidebar-user">
                    <span class="avatar">{{ strtoupper(substr(auth('admin')->user()->name ?? 'A', 0, 1)) }}</span>
                    <span><strong>{{ auth('admin')->user()->name ?? 'Administrator' }}</strong>
                        {{-- <small>{{ str_replace('_', ' ', auth('admin')->user()->role ?? 'admin') }}</small> --}}
                    </span>
                </div>
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button class="logout-button" type="submit">↪ Sign out</button>
                </form>
            </div>
        </aside>

        <main class="admin-main">
            <header class="admin-topbar">
                <button class="mobile-menu" type="button"
                    onclick="document.getElementById('adminSidebar').classList.toggle('open')">☰</button>
                <div><span class="topbar-eyebrow">AURAN JEWELLERY</span><strong>@yield('heading', 'Dashboard')</strong></div>
                <div class="topbar-right"><span class="online-dot"></span> Admin workspace</div>
            </header>
            <section class="admin-content">
                @if (session('success'))
                    <div class="alert-success">{{ session('success') }}</div>
                @endif
                @if (session('error'))
                    <div
                        style="padding:12px 16px;margin-bottom:16px;border-radius:8px;background:#fdecec;color:#9b2525;border:1px solid #f4caca">
                        {{ session('error') }}</div>
                @endif
                @yield('content')
            </section>
        </main>
    </div>
    <script>
        (function() {
            [
                ['categoriesSidebarGroup', 'categoriesSidebarToggle', 'categoriesSidebarSubmenu'],
                ['productsSidebarGroup', 'productsSidebarToggle', 'productsSidebarSubmenu'],
                ['inventorySidebarGroup', 'inventorySidebarToggle', 'inventorySidebarSubmenu'],
                ['ordersSidebarGroup', 'ordersSidebarToggle', 'ordersSidebarSubmenu'],
                ['customersSidebarGroup', 'customersSidebarToggle', 'customersSidebarSubmenu']
            ].forEach(function(ids) {
                const group = document.getElementById(ids[0]);
                const toggle = document.getElementById(ids[1]);
                const submenu = document.getElementById(ids[2]);
                if (!group || !toggle || !submenu) return;

                toggle.addEventListener('click', function() {
                    const expanded = group.classList.toggle('expanded');
                    toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
                });

                submenu.querySelectorAll('a').forEach(function(link) {
                    link.addEventListener('click', function() {
                        group.classList.add('expanded');
                        toggle.setAttribute('aria-expanded', 'true');
                    });
                });
            });

            // Highlight the exact category section selected through the URL hash.
            const categoryLinks = document.querySelectorAll('#categoriesSidebarSubmenu a[data-section]');

            function syncCategorySection() {
                const section = window.location.hash.replace(/^#/, '');
                categoryLinks.forEach(function(link) {
                    const active = !!section && link.dataset.section === section;
                    link.classList.toggle('current', active);
                    if (active) link.setAttribute('aria-current', 'page');
                    else link.removeAttribute('aria-current');
                });
            }
            syncCategorySection();
            window.addEventListener('hashchange', syncCategorySection);
        })();
    </script>
    @stack('scripts')
</body>

</html>
