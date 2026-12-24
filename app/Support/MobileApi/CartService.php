<?php

namespace App\Support\MobileApi;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Server-side cart, coupon and price calculation for mobile app users. */
class CartService
{
    private static function db()
    {
        return DB::connection('mysql');
    }

    /** Cart lines with live price / stock information. */
    public static function lines(int $userId): Collection
    {
        return self::db()->table('api_cart_items as ci')
            ->join('product as p', 'p.id', '=', 'ci.product_id')
            ->leftJoin('stock_table as st', 'st.id', '=', 'ci.stock_id')
            ->leftJoin('size as sz', 'sz.id', '=', 'st.size_id')
            ->leftJoin('color as cl', 'cl.id', '=', 'st.color_id')
            ->where('ci.user_id', $userId)
            ->where('p.status', '1')
            ->orderBy('ci.id')
            ->get([
                'ci.id as cart_item_id',
                'ci.product_id',
                'ci.stock_id',
                'ci.quantity',
                'p.product_name',
                'p.product_photo',
                'p.selling as product_price',
                'p.mrp as product_mrp',
                'st.status as stock_status',
                'st.stock_left',
                'st.selling_price',
                'st.mrp_price',
                'sz.size as size_label',
                'cl.name as color_label',
            ])
            ->map(function ($r) {
                $qty = (int) $r->quantity;
                $price = (float) $r->selling_price > 0 ? (float) $r->selling_price : (float) $r->product_price;
                $mrp = (float) $r->mrp_price > 0 ? (float) $r->mrp_price : (float) $r->product_mrp;
                $stock = (string) $r->stock_status === '1' ? (int) $r->stock_left : 0;
                $parts = [];
                if (!empty($r->size_label) && strtolower(trim($r->size_label)) !== 'free size') {
                    $parts[] = 'Size ' . trim($r->size_label);
                }
                if (!empty($r->color_label)) {
                    $parts[] = trim($r->color_label);
                }

                return [
                    'cart_item_id' => (int) $r->cart_item_id,
                    'product_id' => (int) $r->product_id,
                    'stock_id' => (int) $r->stock_id,
                    'name' => (string) $r->product_name,
                    'variant_label' => $parts ? implode(' · ', $parts) : 'One size',
                    'image' => Catalog::imageUrl($r->product_photo),
                    'quantity' => $qty,
                    'unit_price' => round($price, 2),
                    'mrp' => round($mrp > 0 ? $mrp : $price, 2),
                    'line_total' => round($price * $qty, 2),
                    'stock' => $stock,
                    'available' => $stock >= $qty,
                ];
            })->values();
    }

    /** Coupon code currently applied by the user, if any. */
    public static function appliedCoupon(int $userId): ?string
    {
        $code = self::db()->table('api_cart_coupons')->where('user_id', $userId)->value('code');

        return $code ? (string) $code : null;
    }

    /**
     * Validate a coupon against a subtotal.
     *
     * @return array{coupon: object, discount: float}
     * @throws \DomainException with a user-facing message
     */
    public static function quoteCoupon(string $code, float $subtotal, bool $lock = false): array
    {
        $query = self::db()->table('coupons')->whereRaw('UPPER(code) = ?', [strtoupper(trim($code))])->where('is_active', 1);
        if ($lock) {
            $query->lockForUpdate();
        }
        $coupon = $query->first();

        if (!$coupon) {
            throw new \DomainException('This coupon code is invalid or inactive.');
        }
        $now = now();
        if ($coupon->starts_at && $now->lt(\Carbon\Carbon::parse($coupon->starts_at))) {
            throw new \DomainException('This coupon is not active yet.');
        }
        if ($coupon->expires_at && $now->gt(\Carbon\Carbon::parse($coupon->expires_at))) {
            throw new \DomainException('This coupon has expired.');
        }
        if ($coupon->usage_limit !== null && (int) $coupon->used_count >= (int) $coupon->usage_limit) {
            throw new \DomainException('This coupon has reached its usage limit.');
        }
        if ($subtotal < (float) $coupon->min_order_amount) {
            throw new \DomainException('Your order does not meet the minimum amount for this coupon (minimum ₹' . (float) $coupon->min_order_amount . ').');
        }

        $discount = $coupon->type === 'percentage' ? ($subtotal * (float) $coupon->value / 100) : (float) $coupon->value;
        if ($coupon->max_discount !== null) {
            $discount = min($discount, (float) $coupon->max_discount);
        }

        return ['coupon' => $coupon, 'discount' => round(min($subtotal, max(0, $discount)), 2)];
    }

    /**
     * Shipping, GST, discount and total for a subtotal (same rules as the website checkout:
     * catalogue prices exclude GST, discount is applied before GST).
     *
     * @throws \DomainException when a supplied coupon is not valid
     */
    public static function compute(float $subtotal, ?string $couponCode = null, bool $lock = false): array
    {
        $db = self::db();
        $subtotal = round($subtotal, 2);

        $shippingRule = $db->table('shipping')->where('status', '1')->orderBy('id')->first();
        $shipping = 0.0;

        if ($subtotal > 0) {
            if ($shippingRule && $shippingRule->typ === 'range') {
                if ($subtotal < (float) $shippingRule->range) {
                    $shipping = (float) $shippingRule->amt;
                }
            } elseif ($shippingRule) {
                $shipping = (float) $shippingRule->amt;
            }
        }

        $gstRule = $db->table('gst')->where('igst', '!=', '')->first();
        $gstRate = $gstRule && is_numeric($gstRule->igst) ? (float) $gstRule->igst : 0.0;

        $coupon = null;
        $discount = 0.0;
        if ($couponCode) {
            $quote = self::quoteCoupon($couponCode, $subtotal, $lock);
            $coupon = $quote['coupon'];
            $discount = $quote['discount'];
            if ($coupon->free_shipping) {
                $shipping = 0.0;
            }
        }

        $gst = $gstRate > 0 ? round((max(0, $subtotal - $discount) * $gstRate) / 100, 2) : 0.0;

        return [
            'subtotal' => $subtotal,
            'shipping' => round($shipping, 2),
            'gst' => $gst,
            'gst_rate' => $gstRate,
            'discount' => $discount,
            'coupon' => $coupon,
            'total' => round($subtotal - $discount + $shipping + $gst, 2),
        ];
    }

    /** Full cart payload: items + totals. A coupon that is no longer valid is dropped. */
    public static function summary(int $userId, ?string $couponCode = null): array
    {
        $lines = self::lines($userId);
        $subtotal = (float) $lines->sum('line_total');
        $code = $couponCode ?: self::appliedCoupon($userId);
        $couponError = null;

        try {
            $totals = self::compute($subtotal, $lines->isEmpty() ? null : $code);
        } catch (\DomainException $e) {
            $couponError = $e->getMessage();
            // A saved coupon that stopped being valid is dropped; an explicitly supplied one is just rejected.
            if (!$couponCode) {
                self::db()->table('api_cart_coupons')->where('user_id', $userId)->delete();
            }
            $totals = self::compute($subtotal, null);
        }

        return [
            'items' => $lines->all(),
            'item_count' => (int) $lines->sum('quantity'),
            'subtotal' => $totals['subtotal'],
            'discount' => $totals['discount'],
            'coupon' => $totals['coupon'] ? [
                'code' => (string) $totals['coupon']->code,
                'discount' => $totals['discount'],
                'free_shipping' => (bool) $totals['coupon']->free_shipping,
            ] : null,
            'coupon_error' => $couponError,
            'shipping' => $totals['shipping'],
            'gst' => $totals['gst'],
            'total' => $totals['total'],
            'all_items_available' => $lines->every(fn($l) => $l['available']),
            'is_empty' => $lines->isEmpty(),
        ];
    }
}
