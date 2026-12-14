<?php

namespace App\Http\Controllers\MobileApi;

use App\Support\MobileApi\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CouponController extends BaseController
{
    /** POST /api/coupons – lists currently valid coupons for the customer. */
    public function index(Request $request): JsonResponse
    {
        $userId = (int) $this->user($request)->id;
        $subtotal = (float) CartService::lines($userId)->sum('line_total');
        $now = now();

        $coupons = $this->db()->table('coupons')
            ->where('is_active', 1)
            ->where(function ($q) use ($now) {
                $q->whereNull('starts_at')
                    ->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>=', $now);
            })
            ->where(function ($q) {
                $q->whereNull('usage_limit')
                    ->orWhereColumn('used_count', '<', 'usage_limit');
            })
            ->orderBy('id', 'desc')
            ->get();

        $appliedCode = CartService::appliedCoupon($userId);

        $items = $coupons->map(function ($coupon) use ($subtotal, $appliedCode) {
            $isApplicable = false;
            $message = null;
            $discount = 0.0;

            if ($subtotal <= 0) {
                $message = 'Add items to your cart to use this coupon.';
            } else {
                try {
                    $quote = CartService::quoteCoupon($coupon->code, $subtotal);
                    $isApplicable = true;
                    $discount = $quote['discount'];
                } catch (\DomainException $e) {
                    $message = $e->getMessage();
                }
            }

            return [
                'id' => (int) $coupon->id,
                'code' => (string) $coupon->code,
                'type' => (string) $coupon->type,
                'value' => (float) $coupon->value,
                'min_order_amount' => (float) $coupon->min_order_amount,
                'max_discount' => $coupon->max_discount !== null
                    ? (float) $coupon->max_discount : null,
                'free_shipping' => (bool) $coupon->free_shipping,
                'starts_at' => $coupon->starts_at,
                'expires_at' => $coupon->expires_at,
                'is_applicable' => $isApplicable,
                'is_applied' => strtoupper((string) $appliedCode) === strtoupper((string) $coupon->code),
                'estimated_discount' => $discount,
                'message' => $message,
            ];
        })->values();

        return $this->ok('Coupons fetched successfully.', [
            'coupons' => $items,
            'cart_subtotal' => round($subtotal, 2),
            'applied_coupon' => $appliedCode,
        ]);
    }
    /** POST /api/coupon  { code } – validates against the current cart and applies it. */
    public function apply(Request $request): JsonResponse
    {
        $data = $this->input($request, ['code' => ['required', 'string', 'max:60']]);
        $userId = (int) $this->user($request)->id;

        $subtotal = (float) CartService::lines($userId)->sum('line_total');
        if ($subtotal <= 0) {
            return $this->fail('Your cart is empty.');
        }

        try {
            $quote = CartService::quoteCoupon($data['code'], $subtotal);
        } catch (\DomainException $e) {
            return $this->fail($e->getMessage());
        }

        $this->db()->table('api_cart_coupons')->updateOrInsert(
            ['user_id' => $userId],
            ['code' => $quote['coupon']->code, 'updated_at' => now(), 'created_at' => now()]
        );

        return $this->ok('Coupon applied successfully.', CartService::summary($userId));
    }

    /** POST /api/coupon-delete – removes the applied coupon. */
    public function remove(Request $request): JsonResponse
    {
        $userId = (int) $this->user($request)->id;
        $removed = $this->db()->table('api_cart_coupons')->where('user_id', $userId)->delete();

        return $removed
            ? $this->ok('Coupon removed.', CartService::summary($userId))
            : $this->fail('No coupon is applied.', 404);
    }
}
