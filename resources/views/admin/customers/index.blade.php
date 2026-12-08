@extends('layouts.admin')
@section('title','Customers')
@section('heading','Customer Management')
@section('content')
<style>
.customer-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:18px}.customer-stat,.customer-panel{background:#fff;border:1px solid #eee7e2;border-radius:12px;padding:16px}.customer-stat small{display:block;color:#887e77;font-size:11px}.customer-stat strong{display:block;font-size:24px;margin-top:5px;color:#302925}.customer-toolbar{display:flex;align-items:center;gap:9px;flex-wrap:wrap;margin-bottom:16px}.customer-toolbar input,.customer-toolbar select{height:40px;border:1px solid #e5ddd7;border-radius:8px;padding:0 11px;background:#fff;font:12px 'DM Sans',sans-serif}.customer-toolbar input{min-width:220px;flex:1}.customer-table{width:100%;border-collapse:collapse}.customer-table th,.customer-table td{padding:13px 10px;border-bottom:1px solid #f0ebe7;text-align:left;font-size:12px}.customer-table th{color:#887e77;font-weight:600}.customer-table td small{display:block;color:#938982;margin-top:4px}.customer-link{color:#8b514b;font-weight:700}.customer-pagination{margin-top:14px}.customer-status{display:inline-block;padding:5px 9px;border-radius:20px;background:#fff4df;color:#947333;font-size:10px}.customer-status.active{background:#e8f5ed;color:#287447}.customer-action{display:inline-flex;align-items:center;justify-content:center;min-height:36px;padding:0 13px;border:1px solid #e5d8d5;border-radius:8px;background:#f7eeee;color:#7e4058;font:600 12px 'DM Sans',sans-serif;text-decoration:none;cursor:pointer}.customer-action.primary{background:#82465f;border-color:#82465f;color:#fff}.customer-action:hover{filter:brightness(.97)}@media(max-width:900px){.customer-stats{grid-template-columns:repeat(2,1fr)}.customer-table-wrap{overflow:auto}}
</style>
<div class="customer-stats">
@foreach([['All customers',$counts['all']],['Verified accounts',$counts['active']],['Pending verification',$counts['pending']],['Joined in 30 days',$counts['recent']]] as $stat)
<div class="customer-stat"><small>{{ $stat[0] }}</small><strong>{{ number_format($stat[1]) }}</strong></div>
@endforeach
</div>
<div class="customer-panel">
<form method="GET" class="customer-toolbar">
<input name="q" value="{{ request('q') }}" placeholder="Search name, email, mobile or customer ID">
<select name="status"><option value="">All account states</option><option value="active" @selected(request('status')==='active')>Verified</option><option value="pending" @selected(request('status')==='pending')>Pending verification</option></select>
<button class="customer-action primary" type="submit">Search</button>
<a class="customer-action" href="{{ route('admin.customers.index') }}">Reset</a>
<a class="customer-action" href="{{ route('admin.customers.export') }}">Export CSV</a>
</form>
<div class="customer-table-wrap"><table class="customer-table"><thead><tr><th>Customer</th><th>Mobile</th><th>Orders</th><th>Account</th><th>Registered</th><th></th></tr></thead><tbody>
@forelse($customers as $customer)
<tr>
<td><strong>{{ $customer->name ?: 'Unnamed customer' }}</strong><small>{{ $customer->email ?: 'No email' }} · ID {{ $customer->id }}</small></td>
<td>{{ $customer->mobile ?: '—' }}</td>
<td>{{ number_format((int)($orderCounts[$customer->id] ?? 0)) }}</td>
<td><span class="customer-status {{ (string)$customer->status==='1'?'active':'' }}">{{ (string)$customer->status==='1'?'Verified':'Pending verification' }}</span></td>
<td>{{ $customer->created_at ? \Carbon\Carbon::parse($customer->created_at)->format('d M Y') : '—' }}</td>
<td><a class="customer-link" href="{{ route('admin.customers.show',$customer->id) }}">View profile →</a></td>
</tr>
@empty<tr><td colspan="6" style="text-align:center;padding:35px;color:#887e77">No customers found.</td></tr>@endforelse
</tbody></table></div><div class="customer-pagination">{{ $customers->links() }}</div>
</div>
@endsection
