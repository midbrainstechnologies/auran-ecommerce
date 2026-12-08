@extends('layouts.admin')
@section('title','Customer Profile')
@section('heading','Customer Profile')
@section('content')
<style>
.customer-back{display:inline-block;color:#875269;font-size:12px;font-weight:600;margin-bottom:16px}.customer-profile-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:16px}.customer-card{background:#fff;border:1px solid #eee7e2;border-radius:12px;padding:18px}.customer-card h2{font:600 18px 'Playfair Display',serif;margin:0 0 14px}.customer-kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:16px}.customer-kpi{background:#fff;border:1px solid #eee7e2;border-radius:10px;padding:14px}.customer-kpi small{display:block;color:#8a817a;font-size:10px}.customer-kpi strong{display:block;font-size:21px;margin-top:5px}.customer-detail{display:grid;grid-template-columns:130px 1fr;gap:9px;font-size:12px;margin:9px 0}.customer-detail span:first-child{color:#91867e}.customer-data-table{width:100%;border-collapse:collapse}.customer-data-table th,.customer-data-table td{padding:11px 9px;border-bottom:1px solid #f0ebe7;text-align:left;font-size:11px}.customer-data-table th{color:#8b8179}.customer-section{background:#fff;border:1px solid #eee7e2;border-radius:12px;padding:18px;margin-top:14px}.customer-section h2{font:600 18px 'Playfair Display',serif;margin:0 0 13px}.customer-empty{padding:20px;text-align:center;color:#958b84;font-size:12px}@media(max-width:800px){.customer-profile-grid{grid-template-columns:1fr}.customer-kpis{grid-template-columns:repeat(2,1fr)}}
</style>
<a class="customer-back" href="{{ route('admin.customers.index') }}">← Back to customers</a>
<div class="customer-kpis">
@foreach([['Total orders',$summary['orders']],['Delivered',$summary['delivered']],['Cancelled',$summary['cancelled']],['Successful spend','₹'.number_format($summary['spent'],2)]] as $kpi)
<div class="customer-kpi"><small>{{ $kpi[0] }}</small><strong>{{ $kpi[1] }}</strong></div>
@endforeach
</div>
<div class="customer-profile-grid">
<section class="customer-card"><h2>Customer information</h2>
<div class="customer-detail"><span>Customer ID</span><strong>#{{ $customer->id }}</strong></div>
<div class="customer-detail"><span>Name</span><strong>{{ $customer->name ?: '—' }}</strong></div>
<div class="customer-detail"><span>Email</span><strong>{{ $customer->email ?: '—' }}</strong></div>
<div class="customer-detail"><span>Mobile</span><strong>{{ $customer->mobile ?: '—' }}</strong></div>
<div class="customer-detail"><span>Account status</span><strong>{{ (string)$customer->status==='1'?'Email verified':'Pending verification' }}</strong></div>
<div class="customer-detail"><span>Registered</span><strong>{{ $customer->created_at ? \Carbon\Carbon::parse($customer->created_at)->format('d M Y, h:i A') : '—' }}</strong></div>
</section>
<section class="customer-card"><h2>Saved addresses</h2>
@forelse($addresses as $address)
<div style="padding:10px 0;border-bottom:1px solid #f0ebe7;font-size:12px"><strong>{{ $address->name ?? 'Delivery address' }}</strong><div style="color:#827870;margin-top:4px;line-height:1.6">{{ $address->add1 ?? '' }} {{ $address->add2 ?? '' }}<br>{{ $address->city ?? '' }} {{ $address->zip ?? '' }}<br>{{ $address->mobile ?? '' }}</div></div>
@empty<div class="customer-empty">No saved addresses found.</div>@endforelse
</section>
</div>
<section class="customer-section"><h2>Order history</h2>
<div style="overflow-x:auto"><table class="customer-data-table"><thead><tr><th>Order</th><th>Date</th><th>Amount</th><th>Fulfilment</th><th>Payment</th><th></th></tr></thead><tbody>
@forelse($orders as $order)
<tr><td><strong>{{ $order->order_id ?: '#'.$order->id }}</strong></td><td>{{ $order->date ? \Carbon\Carbon::parse($order->date)->format('d M Y') : '—' }}</td><td>₹{{ number_format((float)$order->amt-(float)$order->discount+(float)$order->shipping+(float)$order->gst,2) }}</td><td>{{ $order->is_cancelled==='1'?'Cancelled':(['1'=>'Placed','2'=>'Accepted','3'=>'Processing','4'=>'Delivered'][(string)$order->status] ?? 'Pending') }}</td><td>{{ $order->status2 ?: '—' }}</td><td><a href="{{ route('admin.orders.show',$order->id) }}" style="color:#875269;font-weight:700">View order →</a></td></tr>
@empty<tr><td colspan="6" class="customer-empty">No registered orders found for this customer.</td></tr>@endforelse
</tbody></table></div><div style="margin-top:12px">{{ $orders->links() }}</div>
</section>
@endsection
