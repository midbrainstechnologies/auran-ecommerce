@extends('layouts.admin')
@section('title','Inventory')
@section('heading','Inventory Management')
@section('content')
<style>
.inv-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:18px 0}.inv-stat,.inv-panel{background:#fff;border:1px solid #eee5e1;border-radius:12px;padding:18px}.inv-stat small{display:block;color:#8c7d76;font-size:11px}.inv-stat strong{font-size:25px}.inv-panel{margin-top:16px;overflow:hidden}.inv-table{width:100%;border-collapse:collapse;font-size:12px}.inv-table th,.inv-table td{padding:12px 10px;border-bottom:1px solid #f0eae7;text-align:left}.inv-table th{color:#8b7770;font-size:10px;text-transform:uppercase}.inv-btn{border:0;border-radius:7px;background:#82465f;color:white;padding:9px 13px;cursor:pointer}.inv-input{border:1px solid #e5dcd8;border-radius:7px;padding:10px;background:#fff}.inv-filter{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px}.inv-tag{font-size:10px;padding:4px 8px;border-radius:20px;background:#f8eeee;color:#8b4058}.inv-tag.ok{background:#edf7f0;color:#28784c}@media(max-width:800px){.inv-stats{grid-template-columns:repeat(2,1fr)}.inv-panel{overflow-x:auto}}
</style>
<div class="page-intro"><span class="topbar-eyebrow">STOCK CONTROL</span><h1>Inventory Overview</h1><p>Manage variant-level quantities and review stock availability.</p></div>
<div class="inv-stats">
<div class="inv-stat"><small>Active products</small><strong>{{$stats['products']}}</strong></div>
<div class="inv-stat"><small>Active variants</small><strong>{{$stats['variants']}}</strong></div>
<div class="inv-stat"><small>Low stock (1–5)</small><strong>{{$stats['low']}}</strong></div>
<div class="inv-stat"><small>Out of stock</small><strong>{{$stats['out']}}</strong></div>
</div>
<div class="inv-panel">
<form class="inv-filter" method="GET">
<input class="inv-input" name="q" value="{{request('q')}}" placeholder="Search product or SKU">
<select class="inv-input" name="stock"><option value="">All stock</option><option value="low" @selected(request('stock')==='low')>Low stock</option><option value="out" @selected(request('stock')==='out')>Out of stock</option><option value="available" @selected(request('stock')==='available')>Available</option></select>
<button class="inv-btn">Apply filters</button><a class="inv-input" href="{{route('admin.inventory.index')}}">Reset</a><a class="inv-input" href="{{route('admin.inventory.history')}}">Stock history</a>
</form>
<table class="inv-table"><thead><tr><th>Product / SKU</th><th>Variant</th><th>MRP</th><th>Selling</th><th>Available</th><th>Status</th><th>Adjust</th></tr></thead><tbody>
@forelse($rows as $row)
<tr><td><strong>{{ $row->product_name }}</strong><br><small>{{ $row->temp_id }}</small></td><td>{{ $row->color_name ?? '—' }} / {{ $row->size_value ?? $row->size_name ?? 'Free size' }}</td><td>₹{{number_format((float)$row->mrp_price,2)}}</td><td>₹{{number_format((float)$row->selling_price,2)}}</td><td><strong>{{$row->stock_left}}</strong></td><td><span class="inv-tag {{$row->stock_left>5?'ok':''}}">{{ $row->stock_left<=0?'Out of stock':($row->stock_left<=5?'Low stock':'In stock') }}</span></td><td><button class="inv-btn" type="button" onclick="document.getElementById('adjust-{{$row->id}}').showModal()">Adjust</button>
<dialog id="adjust-{{$row->id}}" style="border:0;border-radius:12px;padding:22px;max-width:420px;width:calc(100% - 30px)"><form method="POST" action="{{route('admin.inventory.adjust')}}">@csrf<input type="hidden" name="stock_id" value="{{$row->id}}"><h3>Adjust stock</h3><p>{{ $row->product_name }} · Current available: {{$row->stock_left}}</p><label>Action<br><select class="inv-input" name="adjustment_type" required><option value="add">Add quantity</option><option value="remove">Remove quantity</option><option value="set">Set exact available quantity</option></select></label><p><label>Quantity<br><input class="inv-input" type="number" min="0" name="quantity" required></label></p><p><label>Reason<br><input class="inv-input" name="reason" maxlength="500" required placeholder="e.g. Physical stock count"></label></p><button class="inv-btn">Save adjustment</button> <button class="inv-input" type="button" onclick="this.closest('dialog').close()">Cancel</button></form></dialog></td></tr>
@empty<tr><td colspan="7">No stock variants found.</td></tr>@endforelse
</tbody></table><div style="padding-top:16px">{{$rows->links()}}</div>
</div>
@endsection
