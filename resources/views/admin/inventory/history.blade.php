@extends('layouts.admin')
@section('title','Stock History')
@section('heading','Stock History')
@section('content')
<style>.inv-panel{background:#fff;border:1px solid #eee5e1;border-radius:12px;padding:18px;overflow-x:auto}.inv-table{width:100%;border-collapse:collapse;font-size:12px}.inv-table th,.inv-table td{padding:12px;border-bottom:1px solid #f0eae7;text-align:left}.inv-table th{font-size:10px;color:#8b7770;text-transform:uppercase}.inv-input{border:1px solid #e5dcd8;border-radius:7px;padding:10px}.inv-btn{border:0;border-radius:7px;background:#82465f;color:white;padding:9px 13px}</style>
<div class="page-intro"><span class="topbar-eyebrow">AUDIT TRAIL</span><h1>Stock History</h1><p>Manual adjustments recorded by admin users.</p></div>
<div class="inv-panel"><form method="GET" style="display:flex;gap:8px;margin-bottom:16px"><input class="inv-input" name="q" value="{{request('q')}}" placeholder="Search product or SKU"><button class="inv-btn">Search</button><a class="inv-input" href="{{route('admin.inventory.index')}}">Back to inventory</a></form>
<table class="inv-table"><thead><tr><th>Date</th><th>Product</th><th>Type</th><th>Change</th><th>Before</th><th>After</th><th>Reason</th><th>Admin ID</th></tr></thead><tbody>
@forelse($rows as $row)<tr><td>{{$row->created_at}}</td><td>{{$row->product_name}}<br><small>{{$row->temp_id}}</small></td><td>{{ucfirst($row->movement_type)}}</td><td>{{$row->movement_type==='remove'?'-':($row->movement_type==='add'?'+':'=')}}{{$row->quantity}}</td><td>{{$row->before_quantity}}</td><td><strong>{{$row->after_quantity}}</strong></td><td>{{$row->reason}}</td><td>{{$row->created_by ?? '—'}}</td></tr>@empty<tr><td colspan="8">No manual adjustments recorded yet.</td></tr>@endforelse
</tbody></table><div style="padding-top:16px">{{$rows->links()}}</div></div>
@endsection
