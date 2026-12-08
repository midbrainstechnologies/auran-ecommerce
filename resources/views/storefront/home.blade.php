@extends('layouts.storefront')

@section('title', 'Midbrains Ecommerce — A considered approach to everyday wellness')
@section('meta_description', 'Discover considered nutrition and wellness essentials from Auran.')

@section('content')
@php
    $heroProduct = $products->first();
@endphp

<section class="hero">
    <div class="hero-copy">
        <div class="eyebrow"><span class="eyebrow-line"></span> THE ART OF FEELING WELL</div>
        <h1>Wellness,<br>made <em>personal.</em></h1>
        <p class="hero-intro">A more considered approach to everyday nutrition. Thoughtful essentials, made to fit the life you already live.</p>
        <div class="hero-cta-row">
            <a class="button button-primary" href="{{ route('storefront.products.index') }}">Explore the collection <span>↗</span></a>
            <span class="hero-caption">AURAN — EST. FOR EVERYDAY</span>
        </div>
        <div class="hero-trust"><span class="trust-mark">✳</span><span>Thoughtfully chosen. Simply lived.</span></div>
    </div>

    <div class="hero-visual">
        <div class="visual-backdrop"></div>
        <div class="visual-orbit orbit-a"></div>
        <div class="visual-orbit orbit-b"></div>
        <div class="visual-stem stem-a"></div>
        <div class="visual-stem stem-b"></div>
        <div class="hero-image-frame">
            @if($heroProduct && $heroProduct->product_photo)
                <img src="{{ asset(ltrim($heroProduct->product_photo, '/')) }}" alt="{{ $heroProduct->product_name }}" onerror="this.style.display='none'; this.nextElementSibling.hidden=false;">
                <div class="hero-image-fallback" hidden><span>auran</span><small>EVERYDAY WELLNESS</small></div>
            @else
                <div class="hero-image-fallback"><span>auran</span><small>EVERYDAY WELLNESS</small></div>
            @endif
        </div>
        <div class="visual-index"><span>01</span><i></i><span>CONSIDERED WELLNESS</span></div>
        <div class="visual-side-note">THE EVERYDAY<br>EDIT</div>
    </div>
</section>

<section class="values-bar" aria-label="Auran values">
    <div><span class="value-number">01</span><span><b>Thoughtful by nature</b><small>Purpose in every choice</small></span></div>
    <div><span class="value-number">02</span><span><b>Quality, always</b><small>Care in every detail</small></span></div>
    <div><span class="value-number">03</span><span><b>Made for real life</b><small>Wellbeing without the noise</small></span></div>
</section>

<section class="collection-section" id="categories">
    <div class="section-topline"><span>01 / THE COLLECTION</span><span>GOOD THINGS, CHOSEN WELL</span></div>
    <div class="section-heading">
        <div><div class="eyebrow">FIND YOUR EVERYDAY</div><h2>A few good things.<br><em>A better routine.</em></h2></div>
        <p>Explore the essentials that make caring for yourself feel a little more natural.</p>
    </div>
    <div class="collection-cards">
        <a class="collection-card collection-card-one" href="{{ route('storefront.products.index') }}">
            <div class="collection-card-art"><span class="collection-circle"></span><span class="collection-leaf"></span></div>
            <div class="collection-card-meta"><span>01 — DAILY ESSENTIALS</span><b>↗</b></div>
            <h3>The everyday edit</h3>
        </a>
        <a class="collection-card collection-card-two" href="{{ route('storefront.products.index') }}">
            <div class="collection-card-art"><span class="collection-circle"></span><span class="collection-leaf"></span></div>
            <div class="collection-card-meta"><span>02 — FEEL-GOOD FAVOURITES</span><b>↗</b></div>
            <h3>Wellness rituals</h3>
        </a>
        <a class="collection-card collection-card-three" href="{{ route('storefront.products.index') }}">
            <div class="collection-card-art"><span class="collection-circle"></span><span class="collection-leaf"></span></div>
            <div class="collection-card-meta"><span>03 — THOUGHTFUL PICKS</span><b>↗</b></div>
            <h3>Made to discover</h3>
        </a>
    </div>
</section>

<section class="featured-section" id="featured">
    <div class="section-topline"><span>02 / THE AURAN EDIT</span><span>SELECTED FOR YOUR ROUTINE</span></div>
    <div class="featured-heading"><div><div class="eyebrow">A GOOD PLACE TO BEGIN</div><h2>Consider this <em>your sign.</em></h2></div><a class="underlined-link" href="{{ route('storefront.products.index') }}">View all products <span>↗</span></a></div>

    @if($products->isNotEmpty())
        <div class="product-grid">
            @foreach($products as $product)
                <article class="product-card">
                    <a class="product-image" href="{{ route('storefront.products.show', $product->id) }}" aria-label="View {{ $product->product_name }}">
                        @if($product->product_photo)
                            <img src="{{ asset(ltrim($product->product_photo, '/')) }}" alt="{{ $product->product_name }}" loading="lazy" onerror="this.style.display='none'; this.nextElementSibling.hidden=false;">
                            <div class="product-art-fallback" hidden><span>auran</span><small>DAILY WELLNESS</small></div>
                        @else
                            <div class="product-art-fallback"><span>auran</span><small>DAILY WELLNESS</small></div>
                        @endif
                        <span class="quick-view">Discover product <b>↗</b></span>
                    </a>
                    <div class="product-details">
                        <div><h3>{{ $product->product_name }}</h3><p>Thoughtful everyday nutrition</p></div>
                        <div class="product-price">
                            @if($product->selling !== null)<strong>₹{{ number_format((float) $product->selling, 2) }}</strong>@endif
                            @if($product->mrp && (float) $product->mrp > (float) $product->selling)<del>₹{{ number_format((float) $product->mrp, 2) }}</del>@endif
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    @else
        <div class="catalogue-empty"><span>✳</span><h3>Your next favourite is on its way.</h3><p>Products will appear here when the legacy catalogue connection is configured.</p></div>
    @endif
</section>

<section class="manifesto" id="philosophy">
    <div class="manifesto-art"><div class="manifesto-ring"></div><span class="manifesto-word">less,<br><em>but better.</em></span><span class="manifesto-caption">AURAN / OUR PHILOSOPHY</span></div>
    <div class="manifesto-copy">
        <div class="eyebrow">A QUIETER KIND OF WELLNESS</div>
        <h2>Not more.<br><em>More meaningful.</em></h2>
        <p>We believe feeling well is built in the small moments. The choices you return to. The rituals that fit. The essentials that earn their place in your day.</p>
        <a class="underlined-link" href="#">A little about Auran <span>↗</span></a>
    </div>
</section>

<section class="newsletter">
    <div><div class="eyebrow">A NOTE NOW AND THEN</div><h2>A little goodness<br><em>in your inbox.</em></h2></div>
    <div class="newsletter-form"><p>Thoughtful finds, fresh arrivals and notes on everyday wellbeing. No noise, just the good stuff.</p><form action="#" method="get"><label class="sr-only" for="newsletter-email">Email address</label><input id="newsletter-email" type="email" placeholder="Your email address"><button type="button" aria-label="Subscribe">↗</button></form><small>By subscribing, you agree to receive occasional updates from Auran.</small></div>
</section>
@endsection
