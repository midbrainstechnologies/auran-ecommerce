@extends('layouts.admin')
@section('title','Abandoned Carts')
@section('heading','Abandoned Carts')
@section('content')
<style>
.ac-stats{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:18px}.ac-stat,.ac-card{background:#fff;border:1px solid #eee7e2;border-radius:12px;padding:16px}.ac-list{display:grid;gap:12px}.ac-head{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}.ac-muted{color:#82766e;font-size:13px}.ac-items{margin:10px 0 0;padding-left:20px;line-height:1.7}
</style>
<div class="ac-stats">
    <div class="ac-stat"><strong>{{ $carts->total() }}</strong><div class="ac-muted">Unrecovered carts</div></div>
</div>
<div class="ac-list">
@forelse($carts as $cart)
    <article class="ac-card">
        <div class="ac-head">
            <div><strong>{{ $cart->customer_name ?: 'Customer' }}</strong><div class="ac-muted">{{ $cart->customer_email ?: 'No email' }}</div></div>
            <div class="ac-muted">Last activity: {{ $cart->last_activity_at ? \Illuminate\Support\Carbon::parse($cart->last_activity_at)->format('d M Y, h:i A') : '—' }}</div>
        </div>
        <div class="ac-muted">Reminder consent: {{ $cart->consented_at ? 'Yes' : 'No' }} · Reminder sent: {{ $cart->reminder_sent_at ? 'Yes' : 'No' }}</div>
        <ul class="ac-items">
            @foreach($cart->items as $item)
                <li>{{ $item['name'] }} · Qty {{ $item['quantity'] }}</li>
            @endforeach
        </ul>
    </article>
@empty
    <div class="ac-card">No abandoned carts found.</div>
@endforelse
</div>
{{ $carts->links() }}
@endsection
