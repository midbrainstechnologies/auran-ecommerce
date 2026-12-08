@extends('layouts.admin')
@section('title', 'Coupons')
@section('heading', 'Coupons & Discounts')
@section('content')
<style>
.coupon-panel{background:#fff;border:1px solid #eee7e2;border-radius:14px;padding:22px;margin-bottom:22px}
.coupon-panel h2{font-size:16px;margin:0 0 16px;color:#302925}
.coupon-form-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.coupon-form-grid label{display:grid;gap:6px;font-size:12px;color:#6f625a}
.coupon-form-grid input,.coupon-form-grid select,.coupon-edit-form input,.coupon-edit-form select{width:100%;min-width:0;border:1px solid #e5ddd7;border-radius:8px;padding:10px;background:#fff;color:#302925}
.coupon-form-grid .coupon-check,.coupon-edit-form .coupon-check{display:flex;align-items:center;gap:8px}
.coupon-form-grid .coupon-check input,.coupon-edit-form .coupon-check input{width:auto}
.coupon-btn{border:0;border-radius:8px;padding:10px 16px;background:#302925;color:#fff;font-weight:600;cursor:pointer}
.coupon-table{width:100%;border-collapse:collapse}.coupon-table th,.coupon-table td{padding:12px 10px;border-bottom:1px solid #f0ebe7;text-align:left;font-size:12px;vertical-align:top}.coupon-table th{color:#887e77;font-weight:600}
.coupon-edit-form{min-width:230px;display:grid;gap:8px;padding:10px}
@media(max-width:850px){.coupon-form-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:560px){.coupon-form-grid{grid-template-columns:1fr}}
</style>
<div class="admin-page-header"><div><h1>Coupons & Discounts</h1><p>Create and manage promotional codes. Customers can apply one coupon per order.</p></div></div>
<div class="coupon-panel">
    <h2 style="margin:0 0 16px">Create coupon</h2>
    <form method="POST" action="{{ route('admin.coupons.store') }}" class="coupon-form-grid">@csrf
        <label>Coupon code<input name="code" required maxlength="60" placeholder="WELCOME10"></label>
        <label>Discount type<select name="type"><option value="percentage">Percentage</option><option value="fixed">Fixed amount (₹)</option></select></label>
        <label>Discount value<input type="number" name="value" min="0.01" step="0.01" required></label>
        <label>Minimum order (₹)<input type="number" name="min_order_amount" min="0" step="0.01" value="0"></label>
        <label>Maximum discount (₹)<input type="number" name="max_discount" min="0.01" step="0.01"></label>
        <label>Total usage limit<input type="number" name="usage_limit" min="1" step="1" placeholder="Unlimited"></label>
        <label>Starts at<input type="datetime-local" name="starts_at"></label>
        <label>Expires at<input type="datetime-local" name="expires_at"></label>
        <label class="coupon-check"><input type="checkbox" name="free_shipping" value="1"> Free shipping</label>
        <label class="coupon-check"><input type="checkbox" name="is_active" value="1" checked> Active</label>
        <div><button class="coupon-btn" type="submit">Create coupon</button></div>
    </form>
</div>
<div class="coupon-panel"><h2 style="margin:0 0 16px">Existing coupons</h2>
    <div style="overflow:auto"><table class="coupon-table"><thead><tr><th>Code</th><th>Discount</th><th>Minimum</th><th>Usage</th><th>Validity</th><th>Status</th><th>Update</th></tr></thead><tbody>
    @forelse($coupons as $coupon)
    <tr><td><strong>{{ $coupon->code }}</strong></td><td>{{ $coupon->type === 'percentage' ? rtrim(rtrim(number_format($coupon->value,2), '0'), '.') . '%' : '₹'.number_format($coupon->value,2) }} @if($coupon->free_shipping)<small> + free shipping</small>@endif</td><td>₹{{ number_format($coupon->min_order_amount,2) }}</td><td>{{ $coupon->used_count }} / {{ $coupon->usage_limit ?: '∞' }}</td><td><small>{{ $coupon->starts_at ?: 'Immediately' }}<br>{{ $coupon->expires_at ?: 'No expiry' }}</small></td><td>{{ $coupon->is_active ? 'Active' : 'Inactive' }}</td><td>
        <details><summary style="cursor:pointer">Edit</summary>
            <form method="POST" action="{{ route('admin.coupons.update', $coupon->id) }}" class="coupon-edit-form">@csrf @method('PUT')
                <input name="code" value="{{ $coupon->code }}" required>
                <select name="type"><option value="percentage" @selected($coupon->type === 'percentage')>Percentage</option><option value="fixed" @selected($coupon->type === 'fixed')>Fixed amount</option></select>
                <input type="number" name="value" value="{{ $coupon->value }}" min="0.01" step="0.01" required>
                <input type="number" name="min_order_amount" value="{{ $coupon->min_order_amount }}" min="0" step="0.01" placeholder="Minimum order">
                <input type="number" name="max_discount" value="{{ $coupon->max_discount }}" min="0.01" step="0.01" placeholder="Maximum discount">
                <input type="number" name="usage_limit" value="{{ $coupon->usage_limit }}" min="1" placeholder="Usage limit">
                <label><input type="datetime-local" name="starts_at" value="{{ $coupon->starts_at ? \Carbon\Carbon::parse($coupon->starts_at)->format('Y-m-d\TH:i') : '' }}"> Starts</label>
                <label><input type="datetime-local" name="expires_at" value="{{ $coupon->expires_at ? \Carbon\Carbon::parse($coupon->expires_at)->format('Y-m-d\TH:i') : '' }}"> Expires</label>
                <label class="coupon-check"><input type="checkbox" name="free_shipping" value="1" @checked($coupon->free_shipping)> Free shipping</label>
                <label class="coupon-check"><input type="checkbox" name="is_active" value="1" @checked($coupon->is_active)> Active</label>
                <button class="coupon-btn" type="submit">Save changes</button>
            </form>
        </details>
    </td></tr>
    @empty <tr><td colspan="7">No coupons created yet.</td></tr> @endforelse
    </tbody></table></div>{{ $coupons->links() }}
</div>
@endsection
