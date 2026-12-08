<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CouponController extends Controller
{
    public function index()
    {
        return view('admin.coupons.index', [
            'coupons' => DB::connection('mysql')->table('coupons')->orderByDesc('id')->paginate(20),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['code'] = strtoupper(trim($data['code']));
        $data['free_shipping'] = $request->boolean('free_shipping');
        $data['is_active'] = $request->boolean('is_active');
        $data['starts_at'] = $data['starts_at'] ?: null;
        $data['expires_at'] = $data['expires_at'] ?: null;
        $data['max_discount'] = $data['max_discount'] ?: null;
        $data['usage_limit'] = $data['usage_limit'] ?: null;
        $data['created_at'] = now();
        $data['updated_at'] = now();

        DB::connection('mysql')->table('coupons')->insert($data);
        return back()->with('success', 'Coupon created successfully.');
    }

    public function update(Request $request, int $id)
    {
        abort_unless(DB::connection('mysql')->table('coupons')->where('id', $id)->exists(), 404);
        $data = $this->validated($request, $id);
        $data['code'] = strtoupper(trim($data['code']));
        $data['free_shipping'] = $request->boolean('free_shipping');
        $data['is_active'] = $request->boolean('is_active');
        $data['starts_at'] = $data['starts_at'] ?: null;
        $data['expires_at'] = $data['expires_at'] ?: null;
        $data['max_discount'] = $data['max_discount'] ?: null;
        $data['usage_limit'] = $data['usage_limit'] ?: null;
        $data['updated_at'] = now();

        DB::connection('mysql')->table('coupons')->where('id', $id)->update($data);
        return back()->with('success', 'Coupon updated successfully.');
    }

    public function destroy(int $id)
    {
        DB::connection('mysql')->table('coupons')->where('id', $id)->update(['is_active' => 0, 'updated_at' => now()]);
        return back()->with('success', 'Coupon deactivated.');
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:60', Rule::unique('mysql.coupons', 'code')->ignore($ignoreId)],
            'type' => ['required', Rule::in(['percentage', 'fixed'])],
            'value' => ['required', 'numeric', 'gt:0'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'max_discount' => ['nullable', 'numeric', 'gt:0'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ]);
    }
}
