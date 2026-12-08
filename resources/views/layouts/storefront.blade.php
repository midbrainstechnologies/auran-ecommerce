<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f6f5f0">
    <title>@yield('title', 'Auran Jewellery — Everyday jewellery, extraordinary you')</title>
    <meta name="description" content="@yield('meta_description', 'Discover thoughtfully designed jewellery, everyday keepsakes and meaningful gifts from Auran.')">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Raleway:wght@400;500;600;700;800&family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500;1,600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/storefront.css') }}">
    <link rel="stylesheet" href="{{ asset('css/cart.css') }}">
</head>
<body>
    <div class="topline">
        <span>Everyday jewellery, extraordinary you</span>
        <span class="topline-center">A little sparkle, every day.</span>
        <a href="#featured">Discover the collection <span aria-hidden="true">↗</span></a>
    </div>

    <header class="header">
        <a class="wordmark" href="{{ route('storefront.home') }}" aria-label="Auran Jewellery home">
            <span class="wordmark-symbol">a</span>
            <span class="wordmark-name">auran<span>jewellery</span></span>
        </a>

        <nav class="nav" aria-label="Main navigation">
            <a href="{{ route('storefront.products.index') }}">Shop all</a>
            <a href="#categories">Collections</a>
            <a href="#philosophy">Our philosophy</a>
        </nav>

        <div class="header-tools">
            <a class="tool-link search-link" href="#featured" aria-label="Search products">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.6"/><path d="m16 16 4.5 4.5"/></svg>
                <span>Search</span>
            </a>
            <a class="tool-icon" href="#" aria-label="Account">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.2"/><path d="M5.5 20c.6-3.2 3-5 6.5-5s5.9 1.8 6.5 5"/></svg>
            </a>
            <a class="bag" href="{{ route('storefront.cart.index') }}" aria-label="Shopping bag">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 8h14l-1 12H6L5 8Z"/><path d="M9 9V6a3 3 0 0 1 6 0v3"/></svg>
                <span>Bag <b>{{ collect(session('cart', []))->sum('quantity') }}</b></span>
            </a>
        </div>
    </header>

    <main>
        @yield('content')
    </main>

    <footer class="footer">
        <div class="footer-main">
            <div class="footer-brand">
                <a class="wordmark wordmark-footer" href="{{ route('storefront.home') }}">
                    <span class="wordmark-symbol">a</span>
                    <span class="wordmark-name">auran<span>jewellery</span></span>
                </a>
                <p>Make space for a little beauty.<br>One thoughtful choice at a time.</p>
            </div>
            <div class="footer-column"><span class="footer-label">Explore</span><a href="{{ route('storefront.products.index') }}">Shop all</a><a href="#categories">Collections</a><a href="#philosophy">Our philosophy</a></div>
            <div class="footer-column"><span class="footer-label">Help</span><a href="#">Contact us</a><a href="#">Shipping & returns</a><a href="#">FAQs</a></div>
            <div class="footer-note"><span class="footer-label">A note from Auran</span><p>Jewellery for the little details and moments that make a day feel like yours.</p><a href="mailto:hello@auranjewellery.co.in">hello@auranjewellery.co.in ↗</a></div>
        </div>
        <div class="footer-bottom"><span>© {{ date('Y') }} Auran Jewellery</span><span>Made for everyday wellbeing.</span><div><a href="#">Privacy</a><a href="#">Terms</a></div></div>
    </footer>
    @stack('scripts')
</body>
</html>
