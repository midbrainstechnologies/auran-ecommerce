<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Support\OrderMailer;
use App\Support\CartRecovery;
use App\Models\Legacy\LegacyProduct;
use App\Models\Legacy\LegacyStock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use App\Services\ShiprocketOrderService;
use Throwable;

class CheckoutController extends Controller
{

    /**
     * Attach guest orders to a customer only after the customer's mobile has
     * been verified by the storefront OTP flow. Only unassigned guest orders
     * (user_id = 0) with a matching order-address mobile are eligible.
     */
    private function claimGuestOrdersForVerifiedMobile(int $customerId, string $verifiedMobile): int
    {
        $normalizeMobile = static fn($value): string => preg_replace('/\D+/', '', (string) $value);
        $verifiedMobile = $normalizeMobile($verifiedMobile);

        if ($customerId <= 0 || $verifiedMobile === '') {
            return 0;
        }

        $db = DB::connection();
        return $db->transaction(function () use ($db, $customerId, $verifiedMobile, $normalizeMobile) {
            $guestOrders = $db->table('order_table as o')
                ->join('address as a', 'a.id', '=', 'o.address_id')
                ->where('o.user_id', '0')
                ->where('a.user_id', '0')
                ->select(['o.id', 'o.address_id', 'a.mobile'])
                ->orderBy('o.id')
                ->get();

            $matched = $guestOrders->filter(
                fn($order) => $normalizeMobile($order->mobile) === $verifiedMobile
            );

            if ($matched->isEmpty()) {
                return 0;
            }

            $orderIds = $matched->pluck('id')->map(fn($id) => (string) $id)->all();
            $addressIds = $matched->pluck('address_id')->unique()->map(fn($id) => (int) $id)->all();

            $updatedOrders = $db->table('order_table')
                ->whereIn('id', $orderIds)
                ->where('user_id', '0')
                ->update(['user_id' => (string) $customerId]);

            if ($updatedOrders > 0) {
                $db->table('cart')
                    ->whereIn('order_id', $orderIds)
                    ->where('user_id', '0')
                    ->update(['user_id' => (string) $customerId]);

                $db->table('address')
                    ->whereIn('id', $addressIds)
                    ->where('user_id', '0')
                    ->update(['user_id' => (string) $customerId]);
            }

            return $updatedOrders;
        });
    }

    /** Apply one coupon to the current session cart. The code is revalidated again at order creation. */
    public function applyCoupon(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:60']]);
        $subtotal = $this->currentCartSubtotal($request);
        if ($subtotal <= 0) return response()->json(['message' => 'Your bag is empty.'], 422);

        try {
            $quote = $this->couponQuote(strtoupper(trim($data['code'])), $subtotal);
            $request->session()->put('checkout_coupon_code', $quote['coupon']->code);
            return response()->json([
                'message' => 'Coupon applied successfully.',
                'coupon' => ['code' => $quote['coupon']->code, 'discount' => $quote['discount'], 'free_shipping' => (bool) $quote['coupon']->free_shipping],
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        }
    }

    public function removeCoupon(Request $request): JsonResponse
    {
        $request->session()->forget('checkout_coupon_code');
        return response()->json(['message' => 'Coupon removed.']);
    }

    private function currentCartSubtotal(Request $request): float
    {
        $subtotal = 0;
        foreach ($request->session()->get('cart', []) as $line) {
            $product = LegacyProduct::query()->where('status', '1')->find($line['product_id'] ?? 0);
            if (!$product) continue;
            $quantity = max(0, (int) ($line['quantity'] ?? 0));
            $price = (float) $product->selling;
            if (!empty($line['variant_id'])) {
                $variant = LegacyStock::query()->where('status', '1')->where('product_id', $product->id)->where('id', (int) $line['variant_id'])->first();
                if ($variant) $price = (float) $variant->selling_price;
            }
            $subtotal += $price * $quantity;
        }
        return round($subtotal, 2);
    }

    private function couponQuote(string $code, float $subtotal, bool $lock = false): array
    {
        $query = DB::connection()->table('coupons')->whereRaw('UPPER(code) = ?', [$code])->where('is_active', 1);
        if ($lock) $query->lockForUpdate();
        $coupon = $query->first();
        if (!$coupon) throw \Illuminate\Validation\ValidationException::withMessages(['coupon' => 'This coupon code is invalid or inactive.']);
        $now = now();
        if ($coupon->starts_at && $now->lt(\Carbon\Carbon::parse($coupon->starts_at))) throw \Illuminate\Validation\ValidationException::withMessages(['coupon' => 'This coupon is not active yet.']);
        if ($coupon->expires_at && $now->gt(\Carbon\Carbon::parse($coupon->expires_at))) throw \Illuminate\Validation\ValidationException::withMessages(['coupon' => 'This coupon has expired.']);
        if ($coupon->usage_limit !== null && (int) $coupon->used_count >= (int) $coupon->usage_limit) throw \Illuminate\Validation\ValidationException::withMessages(['coupon' => 'This coupon has reached its usage limit.']);
        if ($subtotal < (float) $coupon->min_order_amount) throw \Illuminate\Validation\ValidationException::withMessages(['coupon' => 'Your order does not meet the minimum amount for this coupon.']);
        $discount = $coupon->type === 'percentage' ? ($subtotal * (float) $coupon->value / 100) : (float) $coupon->value;
        if ($coupon->max_discount !== null) $discount = min($discount, (float) $coupon->max_discount);
        $discount = round(min($subtotal, max(0, $discount)), 2);
        return ['coupon' => $coupon, 'discount' => $discount];
    }

    public function summary(Request $request): JsonResponse
    {
        $cart = $request->session()->get('cart', []);
        if (empty($cart)) {
            return response()->json(['message' => 'Your bag is empty.'], 422);
        }

        $items = [];
        $subtotal = 0;
        foreach ($cart as $line) {
            $product = LegacyProduct::query()->where('status', '1')->find($line['product_id'] ?? 0);
            if (!$product) {
                continue;
            }
            $stockQuery = LegacyStock::query()->where('status', '1')->where('product_id', $product->id);
            if (!empty($line['variant_id'])) {
                $stockQuery->where('id', $line['variant_id']);
            }
            $stocks = $stockQuery->get();
            $quantity = (int) ($line['quantity'] ?? 0);
            $stock = (int) $stocks->sum('stock_left');
            $price = !empty($line['variant_id']) && $stocks->first()
                ? (float) $stocks->first()->selling_price
                : (float) $product->selling;
            $subtotal += $price * $quantity;
            $variantLabel = null;
            if (!empty($line['variant_id']) && $stocks->isNotEmpty()) {
                $variantMeta = DB::connection()->table('stock_table as st')
                    ->leftJoin('size as sz', 'sz.id', '=', 'st.size_id')
                    ->leftJoin('color as cl', 'cl.id', '=', 'st.color_id')
                    ->where('st.id', (int) $line['variant_id'])
                    ->first(['sz.size as size_label', 'cl.name as color_label']);
                $variantParts = [];
                if (!empty($variantMeta?->size_label) && strtolower(trim($variantMeta->size_label)) !== 'free size') {
                    $variantParts[] = 'Size ' . trim($variantMeta->size_label);
                }
                if (!empty($variantMeta?->color_label)) {
                    $variantParts[] = trim($variantMeta->color_label);
                }
                $variantLabel = $variantParts ? implode(' · ', $variantParts) : 'One size';
            }
            $photo = trim((string) $product->product_photo);
            $image = $photo === '' ? null : (preg_match('/^https?:\/\//i', $photo) ? $photo : asset(ltrim($photo, '/')));
            $hasActiveVariants = DB::connection()->table('stock_table')->where('status', '1')->where('product_id', $product->id)->exists();
            $hasSelectedVariant = !empty($line['variant_id']) || !$hasActiveVariants;
            $available = $stock >= $quantity && $stocks->isNotEmpty() && $hasSelectedVariant;

            $items[] = [
                'product_id' => (int) $product->id,
                'variant_id' => !empty($line['variant_id']) ? (int) $line['variant_id'] : null,
                'name' => (string) $product->product_name,
                'variant_label' => $variantLabel,
                'image' => $image,
                'url' => route('storefront.products.show', $product->id),
                'quantity' => $quantity,
                'stock' => $stock,
                'unit_price' => $price,
                'line_total' => $price * $quantity,
                'available' => $available,
            ];
        }

        $shippingRule = DB::connection()->table('shipping')->where('status', '1')->orderBy('id')->first();
        $shipping = 0;
        if ($shippingRule && $shippingRule->typ === 'range' && $subtotal < (float) $shippingRule->range) {
            $shipping = (float) $shippingRule->amt;
        } elseif ($shippingRule && $shippingRule->typ !== 'range') {
            $shipping = (float) $shippingRule->amt;
        }

        $gstRule = DB::connection()->table('gst')->where('igst', '!=', '')->first();
        $gstRate = $gstRule && is_numeric($gstRule->igst) ? (float) $gstRule->igst : 0;
        $couponData = null;
        $discount = 0;
        $couponCode = (string) $request->session()->get('checkout_coupon_code', '');
        if ($couponCode !== '') {
            try {
                $couponQuote = $this->couponQuote($couponCode, (float) $subtotal);
                $discount = $couponQuote['discount'];
                $couponData = ['code' => $couponQuote['coupon']->code, 'discount' => $discount, 'free_shipping' => (bool) $couponQuote['coupon']->free_shipping];
                if ($couponQuote['coupon']->free_shipping) $shipping = 0;
            } catch (\Illuminate\Validation\ValidationException $e) {
                $request->session()->forget('checkout_coupon_code');
                $couponCode = '';
            }
        }

        // Catalogue prices are GST-exclusive. Apply product discounts before GST.
        $taxableAmount = max(0, $subtotal - $discount);
        $gst = $gstRate > 0 ? round(($taxableAmount * $gstRate) / 100, 2) : 0;

        $customerId = (int) $request->session()->get('legacy_customer_id', 0);
        $customer = $customerId
            ? DB::connection()->table('user')->where('id', $customerId)->where('typ', '3')->where('status', '1')->first(['id', 'name', 'mobile', 'email'])
            : null;
        if (!$customer) {
            $customerId = 0;
            $request->session()->forget('legacy_customer_id');
        }

        $savedAddresses = $customerId
            ? DB::connection()->table('address')->where('user_id', (string) $customerId)->where('status', '1')->orderByDesc('is_default')->orderByDesc('id')->get(['id', 'name', 'mobile', 'email', 'add1', 'add2', 'city', 'state_id', 'zip', 'is_default'])
            : collect();

        // A signed-in customer with a valid saved mobile number does not need to repeat guest OTP.
        if ($customer && preg_match('/^[6-9][0-9]{9}$/', (string) $customer->mobile)) {
            $request->session()->put('checkout_otp', [
                'mobile' => (string) $customer->mobile,
                'expires_at' => now()->addMinutes(30)->timestamp,
                'verified' => true,
                'attempts' => 0,
            ]);
        }

        return response()->json([
            'items' => $items,
            'customer' => $customer ? ['id' => (int) $customer->id, 'name' => (string) $customer->name, 'mobile' => (string) $customer->mobile, 'email' => (string) $customer->email] : null,
            'authenticated' => (bool) $customer,
            'saved_addresses' => $savedAddresses,

            'subtotal' => round($subtotal, 2),
            'shipping' => round($shipping, 2),
            'gst' => $gst,
            'coupon' => $couponData,
            'discount' => $discount,
            'total' => round($subtotal - $discount + $shipping + $gst, 2),
            'item_count' => array_sum(array_map(fn($line) => (int) ($line['quantity'] ?? 0), $cart)),
            'all_items_available' => count($items) === count($cart) && collect($items)->every(fn($item) => $item['available']),
            'razorpay_enabled' => (bool) (config('services.razorpay.key') && config('services.razorpay.secret')),
        ]);
    }

    public function sendDemoOtp(Request $request): JsonResponse
    {
        $data = $request->validate(['mobile' => ['required', 'string', 'regex:/^[6-9][0-9]{9}$/']]);
        $request->session()->put('checkout_otp', [
            'mobile' => $data['mobile'],
            'expires_at' => now()->addMinutes(10)->timestamp,
            'verified' => false,
            'attempts' => 0,
        ]);

        return response()->json([
            'message' => 'Demo OTP generated. Use 123456 to verify.',
            'demo_otp' => '123456',
            'expires_in' => 600,
        ]);
    }

    public function verifyDemoOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mobile' => ['required', 'string', 'regex:/^[6-9][0-9]{9}$/'],
            'otp' => ['required', 'digits:6'],
        ]);
        $otp = $request->session()->get('checkout_otp');

        if (!$otp || $otp['mobile'] !== $data['mobile'] || $otp['expires_at'] < now()->timestamp) {
            return response()->json(['message' => 'OTP expired. Please request a new OTP.'], 422);
        }
        if (($otp['attempts'] ?? 0) >= 5) {
            $request->session()->forget('checkout_otp');
            return response()->json(['message' => 'Too many attempts. Please request a new OTP.'], 429);
        }
        if (!hash_equals('123456', $data['otp'])) {
            $otp['attempts'] = ($otp['attempts'] ?? 0) + 1;
            $request->session()->put('checkout_otp', $otp);
            return response()->json(['message' => 'Incorrect demo OTP. Please try again.'], 422);
        }
        $otp['verified'] = true;
        $request->session()->put('checkout_otp', $otp);
        // Checkout OTP verifies the order contact number only. It must never replace
        // an already authenticated customer's canonical MySQL user.id.
        $sessionCustomerId = (int) $request->session()->get('legacy_customer_id', 0);
        $sessionCustomer = $sessionCustomerId
            ? DB::connection()->table('user')->where('id', $sessionCustomerId)->where('typ', '3')->where('status', '1')->first()
            : null;

        if ($sessionCustomer) {
            $accountMobile = preg_replace('/\\D+/', '', (string) $sessionCustomer->mobile);
            $verifiedMobile = preg_replace('/\\D+/', '', (string) $data['mobile']);
            $claimedOrders = 0;

            // Never attach orders for a different contact number to an already
            // signed-in account. The verified mobile must match that account.
            if ($accountMobile !== '' && hash_equals($accountMobile, $verifiedMobile)) {
                $claimedOrders = $this->claimGuestOrdersForVerifiedMobile((int) $sessionCustomer->id, $data['mobile']);
            }

            return response()->json([
                'message' => 'Order contact number verified. Your signed-in account remains linked.',
                'customer_exists' => true,
                'customer' => ['name' => $sessionCustomer->name, 'email' => $sessionCustomer->email],
                'customer_id' => (int) $sessionCustomer->id,
                'linked_guest_orders' => $claimedOrders,
            ]);
        }

        $matches = DB::connection()->table('user')
            ->where('mobile', $data['mobile'])->where('typ', '3')->where('status', '1')->limit(2)->get();
        if ($matches->count() === 1) {
            $customer = $matches->first();
            $request->session()->put('legacy_customer_id', (int) $customer->id);
            $claimedOrders = $this->claimGuestOrdersForVerifiedMobile((int) $customer->id, $data['mobile']);
            return response()->json([
                'message' => 'Mobile verified. Welcome back!',
                'customer_exists' => true,
                'customer' => ['name' => $customer->name, 'email' => $customer->email],
                'customer_id' => (int) $customer->id,
                'linked_guest_orders' => $claimedOrders,
            ]);
        }
        if ($matches->count() > 1) {
            return response()->json([
                'message' => 'This mobile number is associated with multiple customer records. Please sign in using Google or email so we can use the correct account.',
                'customer_exists' => false,
                'identity_conflict' => true,
            ], 409);
        }
        return response()->json(['message' => 'Mobile number verified successfully.', 'customer_exists' => false]);
    }

    public function placeOrder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'mobile' => ['required', 'string', 'regex:/^[6-9][0-9]{9}$/'],
            'email' => ['nullable', 'email', 'max:190'],
            'address1' => ['required', 'string', 'max:1000'],
            'address2' => ['nullable', 'string', 'max:1000'],
            'city' => ['required', 'string', 'max:150'],
            'state' => ['required', 'string', 'max:150'],
            'pincode' => ['required', 'string', 'regex:/^[0-9]{6}$/'],
            'address_id' => ['nullable', 'integer'],
            'save_address' => ['nullable', 'boolean'],
            'payment_method' => ['required', 'in:COD'],
        ]);

        $pincodeResult = \App\Support\Delivery\PincodeService::check($data['pincode']);

        if (!$pincodeResult['serviceable']) {
            throw ValidationException::withMessages([
                'pincode' => 'Sorry, delivery is not available at this PIN code.',
            ]);
        }

        $otp = $request->session()->get('checkout_otp');
        if (!$otp || empty($otp['verified']) || $otp['mobile'] !== $data['mobile'] || $otp['expires_at'] < now()->timestamp) {
            throw ValidationException::withMessages(['mobile' => 'Please verify this mobile number before placing your order.']);
        }

        $cart = $request->session()->get('cart', []);
        if (empty($cart)) {
            return response()->json(['message' => 'Your bag is empty.'], 422);
        }

        try {
            $customerId = (int) $request->session()->get('legacy_customer_id', 0);
            if ($customerId && !DB::connection()->table('user')->where('id', $customerId)->where('typ', '3')->where('status', '1')->exists()) {
                $customerId = 0;
            }
            $couponCode = (string) $request->session()->get('checkout_coupon_code', '');
            $result = DB::connection()->transaction(function () use ($data, $cart, $customerId, $couponCode) {
                $connection = DB::connection();
                $prepared = [];
                $subtotal = 0;

                foreach ($cart as $line) {
                    $product = LegacyProduct::query()->where('status', '1')->find($line['product_id'] ?? 0);
                    if (!$product) {
                        throw ValidationException::withMessages(['cart' => 'A product in your bag is no longer available.']);
                    }
                    $quantity = (int) ($line['quantity'] ?? 0);
                    if ($quantity < 1 || $quantity > 10) {
                        throw ValidationException::withMessages(['cart' => 'A cart quantity is invalid.']);
                    }

                    $activeVariantExists = $connection->table('stock_table')
                        ->where('status', '1')->where('product_id', $product->id)->exists();
                    if ($activeVariantExists && empty($line['variant_id'])) {
                        throw ValidationException::withMessages(['cart' => "Please return to your bag and select an option for {$product->product_name}."]);
                    }

                    $stockQuery = $connection->table('stock_table')->where('status', '1')->where('product_id', $product->id);
                    if (!empty($line['variant_id'])) {
                        $stockQuery->where('id', (int) $line['variant_id']);
                    }
                    $stockRows = $stockQuery->orderBy('id')->lockForUpdate()->get();
                    $remaining = $quantity;
                    foreach ($stockRows as $stockRow) {
                        if ($remaining <= 0) break;
                        $available = (int) $stockRow->stock_left;
                        $take = min($available, $remaining);
                        if ($take <= 0) continue;
                        $price = !empty($line['variant_id']) ? (float) $stockRow->selling_price : (float) $product->selling;
                        $prepared[] = ['stock_id' => (int) $stockRow->id, 'quantity' => $take, 'price' => $price];
                        $subtotal += $price * $take;
                        $remaining -= $take;
                    }
                    if ($remaining > 0) {
                        throw ValidationException::withMessages(['cart' => "Insufficient stock for {$product->product_name}. Please update your bag."]);
                    }
                }

                $shippingRule = $connection->table('shipping')->where('status', '1')->orderBy('id')->first();
                $shipping = 0;
                if ($shippingRule && $shippingRule->typ === 'range' && $subtotal < (float) $shippingRule->range) {
                    $shipping = (float) $shippingRule->amt;
                } elseif ($shippingRule && $shippingRule->typ !== 'range') {
                    $shipping = (float) $shippingRule->amt;
                }

                $gstRule = $connection->table('gst')->where('igst', '!=', '')->first();
                $gstRate = $gstRule && is_numeric($gstRule->igst) ? (float) $gstRule->igst : 0;
                $coupon = $couponCode !== '' ? $this->couponQuote($couponCode, (float) $subtotal, true) : null;
                $discount = $coupon['discount'] ?? 0;
                if ($coupon && $coupon['coupon']->free_shipping) $shipping = 0;
                // Catalogue prices are GST-exclusive. Apply product discounts before GST.
                $taxableAmount = max(0, $subtotal - $discount);
                $gst = $gstRate > 0 ? round(($taxableAmount * $gstRate) / 100, 2) : 0;

                if (!empty($data['address_id'])) {
                    if (!$customerId) {
                        throw ValidationException::withMessages(['address_id' => 'Please sign in again to use a saved address.']);
                    }
                    $savedAddress = $connection->table('address')
                        ->where('id', (int) $data['address_id'])
                        ->where('user_id', (string) $customerId)
                        ->where('status', '1')
                        ->first();
                    if (!$savedAddress) {
                        throw ValidationException::withMessages(['address_id' => 'This saved address does not belong to your signed-in account. Please refresh checkout and select it again.']);
                    }
                    $addressId = (int) $savedAddress->id;
                } else {
                    $addressId = $connection->table('address')->insertGetId([
                        'status' => '1',
                        'name' => $data['name'],
                        'mobile' => $data['mobile'],
                        'add1' => $data['address1'],
                        'add2' => $data['address2'] ?? '',
                        'city' => $data['city'],
                        'state_id' => $data['state'],
                        'country_id' => 'India',
                        'zip' => $data['pincode'],
                        'user_id' => (string) $customerId,
                        'tmp_no' => (string) random_int(100000, 999999),
                        'email' => $data['email'] ?? null,
                        'is_default' => 0,
                    ]);
                    if (!empty($data['save_address']) && $customerId) {
                        $connection->table('address')->where('user_id', (string) $customerId)->where('status', '1')->update(['is_default' => 0]);
                        $connection->table('address')->where('id', $addressId)->update(['is_default' => 1]);
                    }
                }

                $orderId = $connection->table('order_table')->insertGetId([
                    'order_id' => 'PENDING',
                    'user_id' => (string) $customerId,
                    'amt' => (string) round($subtotal, 2),
                    'shipping_type' => '',
                    'shipping' => (string) round($shipping, 2),
                    'gst' => (string) $gst,
                    'gst_info' => $gst > 0 ? 'gst' : '',
                    'gst2' => '0',
                    'gst2_info' => '',
                    'coopan_code' => $coupon['coupon']->code ?? '',
                    'discount' => (string) $discount,
                    'coopan_id' => (string) ($coupon['coupon']->id ?? ''),
                    'status' => '1',
                    'is_cancelled' => '0',
                    'status2' => 'Success',
                    'paymode' => 'COD',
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
                $connection->table('order_table')->where('id', $orderId)->update(['order_id' => $orderCode]);
                if ($coupon) $connection->table('coupons')->where('id', $coupon['coupon']->id)->increment('used_count');

                foreach ($prepared as $item) {
                    $connection->table('cart')->insert([
                        'order_id' => (string) $orderId,
                        'user_id' => (string) $customerId,
                        'status' => '1',
                        'product_id' => (string) $item['stock_id'],
                        'quantity' => (string) $item['quantity'],
                        'amt' => (string) round($item['price'], 2),
                        'is_cancelled' => '0',
                        'resone_cancelled' => '',
                    ]);
                    $connection->table('stock_table')->where('id', $item['stock_id'])->decrement('stock_left', $item['quantity']);
                }

                return ['order_id' => $orderId, 'order_code' => $orderCode, 'subtotal' => round($subtotal, 2), 'shipping' => round($shipping, 2), 'gst' => $gst, 'discount' => $discount, 'coupon_code' => $coupon['coupon']->code ?? null, 'total' => round($subtotal - $discount + $shipping + $gst, 2)];
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            return response()->json(['message' => 'We could not place your order. Please try again.'], 500);
        }

        try {
            app(ShiprocketOrderService::class)->createOrder((int) $result['order_id']);
        } catch (Throwable $exception) {
            report($exception);
        }

        OrderMailer::send((int) $result['order_id'], 'placed');
        CartRecovery::markRecovered((int) $request->session()->get('legacy_customer_id', 0));
        $request->session()->forget(['cart', 'checkout_otp', 'checkout_coupon_code']);
        $request->session()->put('last_checkout_order', $result);
        return response()->json(['message' => 'Your order has been placed successfully.', 'order' => $result]);
    }


    /** Create a pending legacy order and a Razorpay order. Stock is not deducted here. */
    public function createRazorpayOrder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'mobile' => ['required', 'string', 'regex:/^[6-9][0-9]{9}$/'],
            'email' => ['nullable', 'email', 'max:190'],
            'address1' => ['required', 'string', 'max:1000'],
            'address2' => ['nullable', 'string', 'max:1000'],
            'city' => ['required', 'string', 'max:150'],
            'state' => ['required', 'string', 'max:150'],
            'pincode' => ['required', 'string', 'regex:/^[0-9]{6}$/'],
            'address_id' => ['nullable', 'integer'],
            'save_address' => ['nullable', 'boolean'],
        ]);

        $pincodeResult = \App\Support\Delivery\PincodeService::check($data['pincode']);

        if (!$pincodeResult['serviceable']) {
            throw ValidationException::withMessages([
                'pincode' => 'Sorry, delivery is not available at this PIN code.',
            ]);
        }

        $otp = $request->session()->get('checkout_otp');
        if (!$otp || empty($otp['verified']) || $otp['mobile'] !== $data['mobile'] || $otp['expires_at'] < now()->timestamp) {
            throw ValidationException::withMessages(['mobile' => 'Please verify this mobile number before continuing.']);
        }

        $key = config('services.razorpay.key');
        $secret = config('services.razorpay.secret');
        if (!$key || !$secret) {
            return response()->json(['message' => 'Online payment is not configured yet. Add RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET to .env.'], 503);
        }

        $cart = $request->session()->get('cart', []);
        if (empty($cart)) return response()->json(['message' => 'Your bag is empty.'], 422);

        try {
            $customerId = (int) $request->session()->get('legacy_customer_id', 0);
            if ($customerId && !DB::connection()->table('user')->where('id', $customerId)->where('typ', '3')->where('status', '1')->exists()) {
                $customerId = 0;
            }
            $couponCode = (string) $request->session()->get('checkout_coupon_code', '');
            $pending = DB::connection()->transaction(function () use ($data, $cart, $customerId, $couponCode) {
                $db = DB::connection();
                $prepared = [];
                $subtotal = 0;
                foreach ($cart as $line) {
                    $product = LegacyProduct::query()->where('status', '1')->find($line['product_id'] ?? 0);
                    if (!$product) throw ValidationException::withMessages(['cart' => 'A product in your bag is no longer available.']);
                    $qty = (int) ($line['quantity'] ?? 0);
                    if ($qty < 1 || $qty > 10) throw ValidationException::withMessages(['cart' => 'A cart quantity is invalid.']);
                    $hasActiveVariants = $db->table('stock_table')->where('status', '1')->where('product_id', $product->id)->exists();
                    if ($hasActiveVariants && empty($line['variant_id'])) {
                        throw ValidationException::withMessages(['cart' => "Please return to your bag and select an option for {$product->product_name}."]);
                    }
                    $query = $db->table('stock_table')->where('status', '1')->where('product_id', $product->id);
                    if (!empty($line['variant_id'])) $query->where('id', (int) $line['variant_id']);
                    $rows = $query->orderBy('id')->lockForUpdate()->get();
                    $available = (int) $rows->sum('stock_left');
                    if ($available < $qty || $rows->isEmpty()) throw ValidationException::withMessages(['cart' => "Insufficient stock for {$product->product_name}."]);
                    $remaining = $qty;
                    foreach ($rows as $row) {
                        if ($remaining <= 0) break;
                        $take = min((int) $row->stock_left, $remaining);
                        if ($take <= 0) continue;
                        $price = !empty($line['variant_id']) ? (float) $row->selling_price : (float) $product->selling;
                        $prepared[] = ['stock_id' => (int) $row->id, 'quantity' => $take, 'price' => $price];
                        $subtotal += $price * $take;
                        $remaining -= $take;
                    }
                }

                $shippingRule = $db->table('shipping')->where('status', '1')->orderBy('id')->first();
                $shipping = 0;
                if ($shippingRule && $shippingRule->typ === 'range' && $subtotal < (float) $shippingRule->range) $shipping = (float) $shippingRule->amt;
                elseif ($shippingRule && $shippingRule->typ !== 'range') $shipping = (float) $shippingRule->amt;
                $gstRule = $db->table('gst')->where('igst', '!=', '')->first();
                $gstRate = $gstRule && is_numeric($gstRule->igst) ? (float) $gstRule->igst : 0;
                $coupon = $couponCode !== '' ? $this->couponQuote($couponCode, (float) $subtotal, true) : null;
                $discount = $coupon['discount'] ?? 0;
                if ($coupon && $coupon['coupon']->free_shipping) $shipping = 0;
                // Catalogue prices are GST-exclusive. Apply product discounts before GST.
                $taxableAmount = max(0, $subtotal - $discount);
                $gst = $gstRate > 0 ? round(($taxableAmount * $gstRate) / 100, 2) : 0;

                if (!empty($data['address_id'])) {
                    if (!$customerId) {
                        throw ValidationException::withMessages(['address_id' => 'Please sign in again to use a saved address.']);
                    }
                    $savedAddress = $db->table('address')
                        ->where('id', (int) $data['address_id'])
                        ->where('user_id', (string) $customerId)
                        ->where('status', '1')
                        ->first();
                    if (!$savedAddress) {
                        throw ValidationException::withMessages(['address_id' => 'This saved address does not belong to your signed-in account. Please refresh checkout and select it again.']);
                    }
                    $addressId = (int) $savedAddress->id;
                } else {
                    $addressId = $db->table('address')->insertGetId([
                        'status' => '1',
                        'name' => $data['name'],
                        'mobile' => $data['mobile'],
                        'add1' => $data['address1'],
                        'add2' => $data['address2'] ?? '',
                        'city' => $data['city'],
                        'state_id' => $data['state'],
                        'country_id' => 'India',
                        'zip' => $data['pincode'],
                        'user_id' => (string) $customerId,
                        'tmp_no' => (string) random_int(100000, 999999),
                        'email' => $data['email'] ?? null,
                        'is_default' => 0,
                    ]);
                    if (!empty($data['save_address']) && $customerId) {
                        $db->table('address')->where('user_id', (string) $customerId)->where('status', '1')->update(['is_default' => 0]);
                        $db->table('address')->where('id', $addressId)->update(['is_default' => 1]);
                    }
                }
                $orderId = $db->table('order_table')->insertGetId([
                    'order_id' => 'PENDING',
                    'user_id' => (string) $customerId,
                    'amt' => (string) round($subtotal, 2),
                    'shipping_type' => '',
                    'shipping' => (string) round($shipping, 2),
                    'gst' => (string) $gst,
                    'gst_info' => $gst > 0 ? 'gst' : '',
                    'gst2' => '0',
                    'gst2_info' => '',
                    'coopan_code' => $coupon['coupon']->code ?? '',
                    'discount' => (string) $discount,
                    'coopan_id' => (string) ($coupon['coupon']->id ?? ''),
                    'status' => '0',
                    'is_cancelled' => '0',
                    'status2' => 'Pending',
                    'paymode' => 'Online',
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
                        'user_id' => (string) $customerId,
                        'status' => '1',
                        'product_id' => (string) $item['stock_id'],
                        'quantity' => (string) $item['quantity'],
                        'amt' => (string) round($item['price'], 2),
                        'is_cancelled' => '0',
                        'resone_cancelled' => '',
                    ]);
                }
                return ['id' => $orderId, 'code' => $orderCode, 'subtotal' => round($subtotal, 2), 'shipping' => round($shipping, 2), 'gst' => $gst, 'discount' => $discount, 'coupon_code' => $coupon['coupon']->code ?? null, 'total' => round($subtotal - $discount + $shipping + $gst, 2)];
            });

            $response = Http::withBasicAuth($key, $secret)->acceptJson()->post('https://api.razorpay.com/v1/orders', [
                'amount' => (int) round($pending['total'] * 100),
                'currency' => 'INR',
                'receipt' => 'ecom' . $pending['id'],
                'notes' => ['legacy_order_id' => (string) $pending['id'], 'order_code' => $pending['code']],
            ]);
            if (!$response->successful() || empty($response->json('id'))) {
                DB::connection()->table('order_table')->where('id', $pending['id'])->update(['status2' => 'Payment Failed']);
                return response()->json(['message' => 'Razorpay could not create the payment. Please try again or choose COD.'], 502);
            }
            $gatewayOrderId = $response->json('id');
            DB::connection()->table('order_table')->where('id', $pending['id'])->update(['razorpay_order_id' => $gatewayOrderId]);
            $request->session()->put('pending_online_order', ['id' => $pending['id'], 'gateway_order_id' => $gatewayOrderId]);

            return response()->json([
                'key' => $key,
                'razorpay_order_id' => $gatewayOrderId,
                'amount' => (int) round($pending['total'] * 100),
                'currency' => 'INR',
                'name' => $data['name'],
                'email' => $data['email'] ?? '',
                'contact' => $data['mobile'],
                'order' => $pending,
            ]);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            return response()->json(['message' => 'We could not start online payment. Please try again.'], 500);
        }
    }

    /** Verify both the checkout signature and the payment status directly with Razorpay. */
    public function verifyRazorpayPayment(Request $request): JsonResponse
    {
        $data = $request->validate([
            'razorpay_order_id' => ['required', 'string', 'max:100'],
            'razorpay_payment_id' => ['required', 'string', 'max:100'],
            'razorpay_signature' => ['required', 'string', 'max:255'],
        ]);
        $pending = $request->session()->get('pending_online_order');
        if (!$pending || !hash_equals((string) $pending['gateway_order_id'], $data['razorpay_order_id'])) {
            return response()->json(['message' => 'This payment session is invalid or expired.'], 422);
        }
        $key = config('services.razorpay.key');
        $secret = config('services.razorpay.secret');
        if (!$key || !$secret) return response()->json(['message' => 'Online payment is not configured.'], 503);

        $expected = hash_hmac('sha256', $data['razorpay_order_id'] . '|' . $data['razorpay_payment_id'], $secret);
        if (!hash_equals($expected, $data['razorpay_signature'])) return response()->json(['message' => 'Payment signature verification failed.'], 422);

        try {
            $paymentResponse = Http::withBasicAuth($key, $secret)->acceptJson()->get('https://api.razorpay.com/v1/payments/' . urlencode($data['razorpay_payment_id']));
            if (!$paymentResponse->successful()) return response()->json(['message' => 'Could not confirm payment with Razorpay. Please contact support before retrying.'], 502);
            $payment = $paymentResponse->json();
            if (($payment['order_id'] ?? '') !== $data['razorpay_order_id'] || ($payment['status'] ?? '') !== 'captured') {
                return response()->json(['message' => 'Razorpay has not confirmed a captured payment yet.'], 422);
            }

            $order = DB::connection()->transaction(function () use ($pending, $data, $payment) {
                $db = DB::connection();
                $row = $db->table('order_table')->where('id', $pending['id'])->lockForUpdate()->first();
                if (!$row || $row->razorpay_order_id !== $data['razorpay_order_id']) throw ValidationException::withMessages(['payment' => 'Order/payment mismatch.']);
                if ($row->status2 === 'Success' && $row->pay_id === $data['razorpay_payment_id']) {
                    return ['id' => $row->id, 'code' => $row->order_id, 'total' => round((float) $row->amt - (float) $row->discount + (float) $row->shipping + (float) $row->gst, 2), 'notify' => false];
                }
                if ($row->status2 === 'Success') throw ValidationException::withMessages(['payment' => 'This order has already been paid.']);
                $expectedPaise = (int) round(((float) $row->amt - (float) $row->discount + (float) $row->shipping + (float) $row->gst) * 100);
                if ((int) ($payment['amount'] ?? 0) !== $expectedPaise) throw ValidationException::withMessages(['payment' => 'The paid amount does not match this order.']);
                $lines = $db->table('cart')->where('order_id', (string) $row->id)->where('is_cancelled', '0')->get();
                if ($lines->isEmpty()) throw ValidationException::withMessages(['cart' => 'Order items were not found.']);
                foreach ($lines as $line) {
                    $stock = $db->table('stock_table')->where('id', $line->product_id)->lockForUpdate()->first();
                    if (!$stock || $stock->status !== '1' || (int) $stock->stock_left < (int) $line->quantity) {
                        throw ValidationException::withMessages(['stock' => 'An item is no longer available in the required quantity. Please contact support.']);
                    }
                }
                foreach ($lines as $line) $db->table('stock_table')->where('id', $line->product_id)->decrement('stock_left', (int) $line->quantity);
                $db->table('order_table')->where('id', $row->id)->update([
                    'paymode' => 'Online',
                    'pay_id' => $data['razorpay_payment_id'],
                    'status2' => 'Success',
                    'status' => '1',
                ]);
                if (!empty($row->coopan_id)) $db->table('coupons')->where('id', (int) $row->coopan_id)->increment('used_count');
                return ['id' => $row->id, 'code' => $row->order_id, 'total' => round(((float) $row->amt - (float) $row->discount + (float) $row->shipping + (float) $row->gst), 2), 'notify' => true];
            });
            try {
                app(ShiprocketOrderService::class)->createOrder((int) $order['id']);
            } catch (Throwable $exception) {
                report($exception);
            }

            if (!empty($order['notify'])) OrderMailer::send((int) $order['id'], 'placed');
            CartRecovery::markRecovered((int) $request->session()->get('legacy_customer_id', 0));
            $request->session()->forget(['cart', 'checkout_otp', 'pending_online_order', 'checkout_coupon_code']);
            $request->session()->put('last_checkout_order', ['order_id' => $order['id'], 'order_code' => $order['code'], 'total' => $order['total']]);
            return response()->json(['message' => 'Payment verified and order placed successfully.', 'order' => $order]);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            return response()->json(['message' => 'Payment was received but order confirmation needs support review. Please contact support with your payment ID.'], 500);
        }
    }

    public function success(Request $request): JsonResponse
    {
        $order = $request->session()->get('last_checkout_order');
        if (!$order) return response()->json(['message' => 'No recent order was found.'], 404);
        return response()->json(['order' => $order]);
    }

    public function pincodeCheck(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pincode' => ['required', 'string', 'regex:/^[0-9]{6}$/'],
        ]);

        $result = \App\Support\Delivery\PincodeService::check($data['pincode']);

        return response()->json([
            'status' => true,
            'message' => $result['serviceable']
                ? 'Delivery is available at this PIN code.'
                : 'Sorry, delivery is not available at this PIN code.',
            'data' => $result,
        ]);
    }
}
