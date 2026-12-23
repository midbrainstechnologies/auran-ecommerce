<?php

namespace App\Support\MobileApi;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns the app user's cart into a legacy `order_table` + `cart` order.
 *
 * Legacy conventions kept: ids are stored as strings, `cart.product_id` holds the
 * stock_table id, status 1=placed 2=accepted 3=processing 4=delivered, 0=awaiting payment.
 */
class OrderService
{
    /**
     * @param string $paymode 'COD' or 'Online'
     * @throws ValidationException|\DomainException
     */
    public static function create(int $userId, int $addressId, string $paymode, ?string $couponCode): array
    {
        $db = DB::connection('mysql');
        $online = $paymode === 'Online';

        return $db->transaction(function () use ($db, $userId, $addressId, $online, $couponCode) {
            $cartRows = $db->table('api_cart_items')->where('user_id', $userId)->orderBy('id')->lockForUpdate()->get();
            if ($cartRows->isEmpty()) {
                throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
            }

            $address = $db->table('address')->where('id', $addressId)->where('user_id', (string) $userId)->where('status', '1')->first();
            if (!$address) {
                throw ValidationException::withMessages(['address_id' => 'Please select a valid delivery address.']);
            }

            $prepared = [];
            $subtotal = 0.0;
            foreach ($cartRows as $row) {
                $stock = $db->table('stock_table')->where('id', $row->stock_id)->lockForUpdate()->first();
                $product = $db->table('product')->where('id', $row->product_id)->where('status', '1')->first();
                $qty = (int) $row->quantity;
                if (!$stock || !$product || (string) $stock->status !== '1' || (int) $stock->product_id !== (int) $product->id) {
                    throw ValidationException::withMessages(['cart' => 'An item in your cart is no longer available. Please review your cart.']);
                }
                if ((int) $stock->stock_left < $qty) {
                    throw ValidationException::withMessages(['cart' => "Insufficient stock for {$product->product_name}. Only {$stock->stock_left} left."]);
                }
                $price = (float) $stock->selling_price > 0 ? (float) $stock->selling_price : (float) $product->selling;
                $prepared[] = ['stock_id' => (int) $stock->id, 'quantity' => $qty, 'price' => $price];
                $subtotal += $price * $qty;
            }

            try {
                $totals = CartService::compute($subtotal, $couponCode, true);
            } catch (\DomainException $e) {
                throw ValidationException::withMessages(['coupon' => $e->getMessage()]);
            }
            $coupon = $totals['coupon'];

            $orderId = $db->table('order_table')->insertGetId([
                'order_id' => 'PENDING',
                'user_id' => (string) $userId,
                'amt' => (string) $totals['subtotal'],
                'shipping_type' => '',
                'shipping' => (string) $totals['shipping'],
                'gst' => (string) $totals['gst'],
                'gst_info' => $totals['gst'] > 0 ? 'gst' : '',
                'gst2' => '0',
                'gst2_info' => '',
                'coopan_code' => $coupon->code ?? '',
                'discount' => (string) $totals['discount'],
                'coopan_id' => (string) ($coupon->id ?? ''),
                'status' => $online ? '0' : '1',
                'is_cancelled' => '0',
                'status2' => $online ? 'Pending' : 'Success',
                'paymode' => $online ? 'Online' : 'COD',
                'pay_id' => '',
                'address_id' => (string) $addressId,
                'pay_release' => '',
                'released_date' => '',
                'cashback' => '',
                'pin_id' => '',
                'delivery_date' => '',
                'delivery_time' => '',
                'delivered_on' => '',
                'vendor_id' => '',
                'is_egg' => '',
                'eg_price' => '',
                'c_with' => '',
            ]);
            $orderCode = '#RWS230' . $orderId;
            $db->table('order_table')->where('id', $orderId)->update(['order_id' => $orderCode]);

            foreach ($prepared as $item) {
                $db->table('cart')->insert([
                    'order_id' => (string) $orderId,
                    'user_id' => (string) $userId,
                    'status' => '1',
                    'product_id' => (string) $item['stock_id'],
                    'quantity' => (string) $item['quantity'],
                    'amt' => (string) round($item['price'], 2),
                    'is_cancelled' => '0',
                    'resone_cancelled' => '',
                ]);
            }

            // COD is confirmed immediately. Online orders reserve nothing until payment is verified.
            if (!$online) {
                foreach ($prepared as $item) {
                    $db->table('stock_table')->where('id', $item['stock_id'])->decrement('stock_left', $item['quantity']);
                }
                if ($coupon) {
                    $db->table('coupons')->where('id', $coupon->id)->increment('used_count');
                }
                self::clearCart($userId);
            }

            return [
                'id' => (int) $orderId,
                'order_code' => $orderCode,
                'payment_method' => $online ? 'Online' : 'COD',
                'subtotal' => $totals['subtotal'],
                'discount' => $totals['discount'],
                'coupon_code' => $coupon->code ?? null,
                'shipping' => $totals['shipping'],
                'gst' => $totals['gst'],
                'total' => $totals['total'],
            ];
        });
    }


    public static function confirmOnlinePayment(
        int $orderId,
        string $paymentId,
        int $paidAmount
    ): array {
        $db = DB::connection('mysql');

        return $db->transaction(function () use ($db, $orderId, $paymentId, $paidAmount) {
            $row = $db->table('order_table')
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();

            if (!$row || $row->paymode !== 'Online') {
                throw ValidationException::withMessages([
                    'payment' => 'Online payment order not found.'
                ]);
            }

            $total = round(
                (float) $row->amt - (float) $row->discount
                    + (float) $row->shipping + (float) $row->gst,
                2
            );

            // Prevent duplicate stock deduction and coupon usage.
            if ($row->status2 === 'Success') {
                if ($row->pay_id === $paymentId) {
                    return ['notify' => false];
                }

                throw ValidationException::withMessages([
                    'payment' => 'This order has already been paid.'
                ]);
            }

            if ((int) $paidAmount !== (int) round($total * 100)) {
                throw ValidationException::withMessages([
                    'payment' => 'The paid amount does not match this order.'
                ]);
            }

            $lines = $db->table('cart')
                ->where('order_id', (string) $row->id)
                ->where('is_cancelled', '0')
                ->get();

            if ($lines->isEmpty()) {
                throw ValidationException::withMessages([
                    'cart' => 'Order items were not found.'
                ]);
            }

            foreach ($lines as $line) {
                $stock = $db->table('stock_table')
                    ->where('id', $line->product_id)
                    ->lockForUpdate()
                    ->first();

                if (
                    !$stock ||
                    (string) $stock->status !== '1' ||
                    (int) $stock->stock_left < (int) $line->quantity
                ) {
                    throw ValidationException::withMessages([
                        'stock' => 'An item is no longer available in the required quantity.'
                    ]);
                }
            }

            foreach ($lines as $line) {
                $db->table('stock_table')
                    ->where('id', $line->product_id)
                    ->decrement('stock_left', (int) $line->quantity);
            }

            $db->table('order_table')->where('id', $row->id)->update([
                'paymode' => 'Online',
                'pay_id' => $paymentId,
                'status2' => 'Success',
                'status' => '1',
            ]);

            if (!empty($row->coopan_id)) {
                $db->table('coupons')
                    ->where('id', (int) $row->coopan_id)
                    ->increment('used_count');
            }

            self::clearCart((int) $row->user_id);

            return ['notify' => true];
        });
    }


    public static function clearCart(int $userId): void
    {
        $db = DB::connection('mysql');
        $db->table('api_cart_items')->where('user_id', $userId)->delete();
        $db->table('api_cart_coupons')->where('user_id', $userId)->delete();
    }

    public static function statusLabel(object $o): string
    {
        if ((string) ($o->is_cancelled ?? '0') === '1') {
            return 'Cancelled';
        }
        if ((string) $o->status === '0') {
            return $o->status2 === 'Payment Failed' ? 'Payment Failed' : 'Payment Pending';
        }

        return match ((string) $o->status) {
            '2' => 'Confirmed',
            '3' => 'Processing',
            '4' => 'Delivered',
            default => 'Placed',
        };
    }
}
