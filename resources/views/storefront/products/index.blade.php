@extends('layouts.storefront')

@section('title', 'Shop all products — Midbrains Ecommerce')
@section('meta_description', 'Explore the Midbrains Ecommerce collection of everyday wellness and nutrition essentials.')

@section('content')
<section class="catalogue-page">
    <div class="catalogue-hero">
        <div class="eyebrow">THE AURAN COLLECTION</div>
        <h1>Good things,<br><em>chosen well.</em></h1>
        <p>Thoughtful nutrition essentials for the routines that make you feel your best.</p>
    </div>

    <div class="catalogue-toolbar">
        <div class="catalogue-count">{{ $products->total() }} {{ $products->total() === 1 ? 'product' : 'products' }} <span>— Made for everyday</span></div>
        <form class="catalogue-controls" method="GET" action="{{ route('storefront.products.index') }}">
            <label class="catalogue-search"><span class="sr-only">Search products</span><input type="search" name="q" value="{{ $searchTerm }}" placeholder="Search the collection"><button type="submit" aria-label="Search">⌕</button></label>
            <label class="sr-only" for="catalogue-sort">Sort products</label>
            <select id="catalogue-sort" name="sort" onchange="this.form.submit()">
                <option value="latest" @selected($sort === 'latest')>Recently added</option>
                <option value="name" @selected($sort === 'name')>Name A–Z</option>
                <option value="price_low" @selected($sort === 'price_low')>Price: low to high</option>
                <option value="price_high" @selected($sort === 'price_high')>Price: high to low</option>
            </select>
            @if($searchTerm !== '')<a class="clear-search" href="{{ route('storefront.products.index') }}">Clear</a>@endif
        </form>
    </div>

    @if($products->isNotEmpty())
        <div class="catalogue-grid">
            @foreach($products as $item)
                @php
                    $image = $item->product_photo;
                    $imageUrl = $image ? (\Illuminate\Support\Str::startsWith($image, ['http://', 'https://']) ? $image : asset(ltrim($image, '/'))) : null;
                @endphp
                <article class="catalogue-card">
                    <a class="catalogue-card-image" href="{{ route('storefront.products.show', $item->id) }}" aria-label="View {{ $item->product_name }}">
                        @if($imageUrl)
                            <img src="{{ $imageUrl }}" alt="{{ $item->product_name }}" loading="lazy" onerror="this.style.display='none'; this.nextElementSibling.hidden=false;">
                            <div class="product-art-fallback" hidden><span>auran</span><small>DAILY WELLNESS</small></div>
                        @else
                            <div class="product-art-fallback"><span>auran</span><small>DAILY WELLNESS</small></div>
                        @endif
                        <span class="catalogue-card-action">Discover product <b>↗</b></span>
                    </a>
                    <div class="product-details">
                        <div><h3><a href="{{ route('storefront.products.show', $item->id) }}">{{ $item->product_name }}</a></h3><p>Thoughtful everyday nutrition</p></div>
                        <div class="product-price">
                            <strong>₹{{ number_format((float) $item->selling, 2) }}</strong>
                            @if((float) $item->mrp > (float) $item->selling)<del>₹{{ number_format((float) $item->mrp, 2) }}</del>@endif
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
        <div class="catalogue-pagination">{{ $products->links() }}</div>
    @else
        <div class="catalogue-empty"><span>✳</span><h2>No products found.</h2><p>Try another search, or explore the full collection.</p><a class="button button-primary" href="{{ route('storefront.products.index') }}">View all products <span>↗</span></a></div>
    @endif
</section>
@endsection
