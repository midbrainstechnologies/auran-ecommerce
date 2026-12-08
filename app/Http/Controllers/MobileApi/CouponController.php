<?php

namespace App\Http\Controllers\MobileApi;

use App\Support\MobileApi\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CouponController extends BaseController
{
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
