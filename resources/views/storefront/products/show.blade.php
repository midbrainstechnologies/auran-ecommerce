@extends('layouts.storefront')

@section('title', $product->product_name . ' — Midbrains Ecommerce')
@section('meta_description', \Illuminate\Support\Str::limit(strip_tags((string) $product->product_description), 155))

@section('content')
@php
    $mainImage = $product->product_photo;
    $mainImageUrl = $mainImage ? (\Illuminate\Support\Str::startsWith($mainImage, ['http://', 'https://']) ? $mainImage : asset(ltrim($mainImage, '/'))) : null;
    $gallery = collect();
    if ($mainImageUrl) $gallery->push($mainImageUrl);
    foreach ($product->images as $image) {
        $path = $image->file_path ?: $image->file_name;
        if ($path) $gallery->push(\Illuminate\Support\Str::startsWith($path, ['http://', 'https://']) ? $path : asset(ltrim($path, '/')));
    }
    $gallery = $gallery->unique()->values();
    $availableVariants = $product->variants->filter(fn ($variant) => (int) $variant->stock_left > 0);
@endphp

<div class="product-breadcrumb"><a href="{{ route('storefront.home') }}">Home</a><span>/</span><a href="{{ route('storefront.products.index') }}">Shop</a><span>/</span><span>{{ $product->product_name }}</span></div>
<section class="product-detail-page">
    <div class="product-gallery">
        <div class="product-main-image" id="product-main-image">
            @if($gallery->isNotEmpty())
                <img src="{{ $gallery->first() }}" alt="{{ $product->product_name }}" id="active-product-image">
            @else
                <div class="product-art-fallback"><span>auran</span><small>DAILY WELLNESS</small></div>
            @endif
        </div>
        @if($gallery->count() > 1)
            <div class="product-thumbnails" aria-label="Product images">
                @foreach($gallery as $image)
                    <button type="button" class="product-thumbnail @if($loop->first) is-active @endif" data-image="{{ $image }}" aria-label="View image {{ $loop->iteration }}"><img src="{{ $image }}" alt=""></button>
                @endforeach
            </div>
        @endif
    </div>

    <div class="product-information">
        <div class="eyebrow">A THOUGHTFUL EVERYDAY ESSENTIAL</div>
        <h1>{{ $product->product_name }}</h1>
        <div class="detail-price"><strong>₹{{ number_format((float) $product->selling, 2) }}</strong>@if((float) $product->mrp > (float) $product->selling)<del>₹{{ number_format((float) $product->mrp, 2) }}</del><span class="detail-save">You save ₹{{ number_format((float) $product->mrp - (float) $product->selling, 2) }}</span>@endif</div>
        <div class="detail-divider"></div>
        <p class="product-short-copy">A considered addition to your everyday routine. Explore the details and choose the option that works for you.</p>

        <form method="POST" action="{{ route('storefront.cart.store') }}" class="product-purchase-form">
            @csrf
            <input type="hidden" name="product_id" value="{{ $product->id }}">
            @if($availableVariants->isNotEmpty())
                <div class="variant-block">
                    <label for="product-variant">Choose an option</label>
                    <select id="product-variant" name="variant_id" required>
                        <option value="">Select an available option</option>
                        @foreach($availableVariants as $variant)
                            <option value="{{ $variant->id }}" @selected(old('variant_id') == $variant->id)>
                                {{ $variant->size_id ? 'Option ' . $variant->size_id : 'Standard' }} — {{ (int) $variant->stock_left }} available
                            </option>
                        @endforeach
                    </select>
                    @error('variant_id')<small class="form-error">{{ $message }}</small>@enderror
                </div>
            @endif

            <div class="detail-quantity">
                <label for="product-quantity">Quantity</label>
                <div class="quantity-control">
                    <button type="button" data-quantity="minus" aria-label="Decrease quantity">−</button>
                    <input id="product-quantity" name="quantity" type="number" value="{{ old('quantity', 1) }}" min="1" max="10" inputmode="numeric" required>
                    <button type="button" data-quantity="plus" aria-label="Increase quantity">+</button>
                </div>
                @error('quantity')<small class="form-error">{{ $message }}</small>@enderror
            </div>
            <button class="button button-primary detail-add-button" type="submit">Add to bag <span>↗</span></button>
        </form>
        <p class="cart-coming-note">Stock is checked again when you add an item to your bag.</p>
        <div class="detail-perks"><div><span>01</span><p>Thoughtfully selected essentials</p></div><div><span>02</span><p>Secure checkout experience</p></div><div><span>03</span><p>Support when you need it</p></div></div>
        <div class="product-description"><h2>A little more about it</h2><div>{{ trim(strip_tags((string) $product->product_description)) !== '' ? trim(strip_tags((string) $product->product_description)) : 'More product information will be added soon.' }}</div></div>
    </div>
</section>

@if($relatedProducts->isNotEmpty())
<section class="related-products"><div class="related-heading"><div class="eyebrow">MORE TO EXPLORE</div><h2>You may also <em>like.</em></h2></div><div class="catalogue-grid related-grid">
    @foreach($relatedProducts as $item)
        @php $relatedImage = $item->product_photo; $relatedImageUrl = $relatedImage ? (\Illuminate\Support\Str::startsWith($relatedImage, ['http://', 'https://']) ? $relatedImage : asset(ltrim($relatedImage, '/'))) : null; @endphp
        <article class="catalogue-card"><a class="catalogue-card-image" href="{{ route('storefront.products.show', $item->id) }}">@if($relatedImageUrl)<img src="{{ $relatedImageUrl }}" alt="{{ $item->product_name }}" loading="lazy">@else<div class="product-art-fallback"><span>auran</span><small>DAILY WELLNESS</small></div>@endif<span class="catalogue-card-action">Discover product <b>↗</b></span></a><div class="product-details"><div><h3><a href="{{ route('storefront.products.show', $item->id) }}">{{ $item->product_name }}</a></h3><p>Thoughtful everyday nutrition</p></div><div class="product-price"><strong>₹{{ number_format((float) $item->selling, 2) }}</strong></div></div></article>
    @endforeach
</div></section>
@endif
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const mainImage = document.getElementById('active-product-image');
    document.querySelectorAll('.product-thumbnail').forEach((button) => button.addEventListener('click', () => {
        if (mainImage) mainImage.src = button.dataset.image;
        document.querySelectorAll('.product-thumbnail').forEach((item) => item.classList.remove('is-active'));
        button.classList.add('is-active');
    }));
    const quantity = document.getElementById('product-quantity');
    document.querySelectorAll('[data-quantity]').forEach((button) => button.addEventListener('click', () => {
        const current = Number(quantity.value || 1);
        quantity.value = button.dataset.quantity === 'plus' ? Math.min(10, current + 1) : Math.max(1, current - 1);
    }));
});
</script>
@endpush
