@extends('layouts.admin')
@section('title','Orders')
@section('heading','Order Management')
@section('content')
<style>
.order-stats{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px;margin-bottom:18px}.order-stat,.order-panel{background:#fff;border:1px solid #eee7e2;border-radius:12px;padding:16px}.order-stat small{display:block;color:#887e77;font-size:11px}.order-stat strong{display:block;font-size:24px;margin-top:5px;color:#302925}.order-toolbar{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px}.order-toolbar input,.order-toolbar select{border:1px solid #e5ddd7;border-radius:8px;padding:10px;background:#fff}.order-toolbar input[name=q]{min-width:220px;flex:1}.order-table{width:100%;border-collapse:collapse}.order-table th,.order-table td{padding:12px 10px;border-bottom:1px solid #f0ebe7;text-align:left;font-size:12px}.order-table th{color:#887e77;font-weight:600}.order-table td small{display:block;color:#938982;margin-top:4px}.status-pill{display:inline-block;padding:5px 9px;border-radius:20px;background:#f4eee9;color:#5b4a40;font-size:10px}.status-pill.cancelled{background:#fce9e7;color:#a33d32}.status-pill.paid{background:#e8f5ed;color:#287447}.order-view{color:#8b514b;font-weight:600;text-decoration:none}.order-pagination{margin-top:14px}@media(max-width:900px){.order-stats{grid-template-columns:repeat(2,1fr)}.order-table-wrap{overflow:auto}}
</style>
<div class="order-stats">
@foreach([['All Orders',$counts['all']],['Pending',$counts['pending']],['Processing',$counts['processing']],['Delivered',$counts['delivered']],['Cancelled',$counts['cancelled']]] as $stat)
<div class="order-stat"><small>{{ $stat[0] }}</small><strong>{{ number_format($stat[1]) }}</strong></div>
@endforeach
</div>
<div class="order-panel">
<form method="GET" class="order-toolbar">
<input name="q" value="{{ request('q') }}" placeholder="Search order, customer or mobile">
<select name="status"><option value="">All fulfilment statuses</option><option value="1" @selected(request('status')==='1')>Placed</option><option value="2" @selected(request('status')==='2')>Accepted</option><option value="3" @selected(request('status')==='3')>Processing / Shipped</option><option value="4" @selected(request('status')==='4')>Delivered</option><option value="cancelled" @selected(request('status')==='cancelled')>Cancelled</option></select>
<select name="payment"><option value="">All payment states</option><option value="paid" @selected(request('payment')==='paid')>Paid / Successful</option><option value="pending" @selected(request('payment')==='pending')>Pending / Failed</option></select>
<input type="date" name="from" value="{{ request('from') }}" aria-label="From date"><input type="date" name="to" value="{{ request('to') }}" aria-label="To date">
<button class="btn-primary" type="submit">Filter</button><a href="{{ route('admin.orders.index') }}" class="btn-secondary">Reset</a>
</form>
<div class="order-table-wrap"><table class="order-table"><thead><tr><th>Order</th><th>Customer</th><th>Date</th><th>Amount</th><th>Fulfilment</th><th>Payment</th><th></th></tr></thead><tbody>
@forelse($orders as $order)
<tr><td><strong>{{ $order->order_id ?: '#'.$order->id }}</strong><small>ID {{ $order->id }}</small></td><td>{{ $order->customer_name ?: $order->recipient ?: 'Guest' }}<small>{{ $order->recipient_mobile }}</small></td><td>{{ $order->date ? \Carbon\Carbon::parse($order->date)->format('d M Y') : '—' }}</td><td>₹{{ number_format((float)$order->amt-(float)$order->discount+(float)$order->shipping+(float)$order->gst,2) }}</td><td><span class="status-pill {{ $order->is_cancelled==='1'?'cancelled':'' }}">{{ $order->is_cancelled==='1'?'Cancelled':($statusLabels[(string)$order->status] ?? 'Unknown') }}</span></td><td><span class="status-pill {{ $order->status2==='Success'?'paid':'' }}">{{ $order->status2 ?: 'Unknown' }}</span><small>{{ $order->paymode ?: '—' }}</small></td><td><a class="order-view" href="{{ route('admin.orders.show',$order->id) }}">View order →</a></td></tr>
@empty<tr><td colspan="7" style="text-align:center;padding:35px;color:#887e77">No orders found.</td></tr>@endforelse
</tbody></table></div><div class="order-pagination">{{ $orders->links() }}</div>
</div>
@endsection
