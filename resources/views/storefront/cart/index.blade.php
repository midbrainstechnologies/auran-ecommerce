@extends('layouts.storefront')

@section('title', 'Your bag — Midbrains Ecommerce')
@section('meta_description', 'Review the thoughtful essentials in your Auran shopping bag.')

@section('content')
<section class="cart-page">
    <div class="cart-heading">
        <div class="eyebrow">YOUR AURAN EDIT</div>
        <h1>Your bag<span>.</span></h1>
        <p>A few good choices, all in one place.</p>
    </div>

    @if(session('success'))<div class="cart-alert cart-alert-success" role="status">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="cart-alert cart-alert-error" role="alert">{{ session('error') }}</div>@endif

    @if($lines->isNotEmpty())
        <div class="cart-layout">
            <div class="cart-items">
                <div class="cart-items-head"><span>ITEM</span><span>QUANTITY</span><span>TOTAL</span></div>
                @foreach($lines as $line)
                    @php
                        $image = $line['image'];
                        $imageUrl = $image ? (\Illuminate\Support\Str::startsWith($image, ['http://', 'https://']) ? $image : asset(ltrim($image, '/'))) : null;
                    @endphp
                    <article class="cart-item">
                        <a class="cart-item-image" href="{{ route('storefront.products.show', $line['product']->id) }}">
                            @if($imageUrl)<img src="{{ $imageUrl }}" alt="{{ $line['product']->product_name }}">@else<span>auran</span>@endif
                        </a>
                        <div class="cart-item-info">
                            <h2><a href="{{ route('storefront.products.show', $line['product']->id) }}">{{ $line['product']->product_name }}</a></h2>
                            @if($line['variant'])<p>Option {{ $line['variant']->size_id ?: 'Standard' }}</p>@endif
                            <p class="cart-unit-price">₹{{ number_format($line['unit_price'], 2) }} each</p>
                            @unless($line['available'])<p class="cart-stock-warning">Stock has changed. Update the quantity or remove this item.</p>@endunless
                            <form method="POST" action="{{ route('storefront.cart.remove') }}" class="cart-remove-form">
                                @csrf
                                <input type="hidden" name="item_key" value="{{ $line['key'] }}">
                                <button type="submit">Remove</button>
                            </form>
                        </div>
                        <form method="POST" action="{{ route('storefront.cart.update') }}" class="cart-quantity-form">
                            @csrf
                            <input type="hidden" name="item_key" value="{{ $line['key'] }}">
                            <label class="sr-only" for="quantity-{{ $loop->index }}">Quantity for {{ $line['product']->product_name }}</label>
                            <input
                                id="quantity-{{ $loop->index }}"
                                type="number"
                                name="quantity"
                                min="1"
                                max="10"
                                value="{{ $line['quantity'] }}"
                                aria-label="Quantity for {{ $line['product']->product_name }}"
                                onchange="this.form.requestSubmit()"
                                oninput="this.form.classList.add('is-editing')"
                            >

                        </form>
                        <strong class="cart-line-total">₹{{ number_format($line['line_total'], 2) }}</strong>
                    </article>
                @endforeach
                <a class="cart-continue" href="{{ route('storefront.products.index') }}">← Continue shopping</a>
            </div>

            <aside class="cart-summary">
                <div class="eyebrow">A CLEAR LITTLE SUMMARY</div>
                <h2>Order summary</h2>
                <div class="cart-summary-row"><span>Subtotal</span><strong>₹{{ number_format($subtotal, 2) }}</strong></div>
                <div class="cart-summary-row"><span>Shipping</span><span>Calculated at checkout</span></div>
                <div class="cart-summary-total"><span>Subtotal</span><strong>₹{{ number_format($subtotal, 2) }}</strong></div>
                <p>Taxes and shipping will be confirmed before you place your order.</p>
                <button class="button button-primary cart-checkout-disabled" type="button" disabled>Continue to checkout <span>↗</span></button>
                <small>Secure checkout will be enabled in the next phase.</small>
            </aside>
        </div>
    @else
        <div class="cart-empty">
            <span class="cart-empty-mark">a</span>
            <h2>Your bag is taking a little breather.</h2>
            <p>Explore the collection and find something that feels right for your everyday.</p>
            <a class="button button-primary" href="{{ route('storefront.products.index') }}">Explore the collection <span>↗</span></a>
        </div>
    @endif
</section>
@endsection
