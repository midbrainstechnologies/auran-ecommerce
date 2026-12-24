<?php

namespace App\Http\Controllers\MobileApi;

use App\Support\CartRecovery;
use App\Support\MobileApi\CartService;
use App\Support\MobileApi\OrderService;
use App\Support\OrderMailer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Log;

class OrderController extends BaseController
{
    /**
     * POST /api/checkout
     *   payment_method : COD (default) | Online
     *   address_id     : optional – defaults to the address chosen in Select Address
     *   coupon_code    : optional – defaults to the coupon applied via Coupon
     *   preview        : 1 → only return the order summary (items, address, totals); nothing is created
     *
     * COD   → order is placed immediately.
     * Online→ order is created as "Payment Pending" and a Razorpay order is returned; call
     *         Update Payment with the Razorpay result to confirm it.
     */
    public function checkout(Request $request): JsonResponse
    {
        $data = $this->input($request, [
            'payment_method' => ['nullable', 'in:COD,cod,Online,online,ONLINE'],
            'address_id' => ['nullable', 'integer', 'min:1'],
            'coupon_code' => ['nullable', 'string', 'max:60'],
            'preview' => ['nullable', 'boolean'],
        ]);
        $user = $this->user($request);
        $userId = (int) $user->id;
        $db = $this->db();

        $addressQuery = $db->table('address')->where('user_id', (string) $userId)->where('status', '1');
        $address = !empty($data['address_id'])
            ? $addressQuery->where('id', $data['address_id'])->first()
            : $addressQuery->orderByDesc('is_default')->orderByDesc('id')->first();
        if (!$address) {
            return $this->fail(!empty($data['address_id']) ? 'Address not found.' : 'Please add a delivery address first.', 422);
        }

        $couponCode = !empty($data['coupon_code']) ? trim($data['coupon_code']) : null;
        $summary = CartService::summary($userId, $couponCode);
        if ($summary['is_empty']) {
            return $this->fail('Your cart is empty.');
        }
        if ($couponCode && $summary['coupon_error']) {
            return $this->fail($summary['coupon_error']);
        }

        if (!empty($data['preview'])) {
            return $this->ok('Checkout summary fetched successfully.', $summary + [
                'address' => $this->formatAddress($address),
                'razorpay_enabled' => (bool) (config('services.razorpay.key') && config('services.razorpay.secret')),
            ]);
        }
        if (!$summary['all_items_available']) {
            return $this->fail('Some items in your cart are out of stock or exceed the available quantity. Please review your cart.', 422, $summary);
        }

        $online = strtolower((string) ($data['payment_method'] ?? 'COD')) === 'online';
        $key = config('services.razorpay.key');
        $secret = config('services.razorpay.secret');
        if ($online && (!$key || !$secret)) {
            return $this->fail('Online payment is not configured yet. Please choose COD.', 503);
        }

        try {
            $order = OrderService::create($userId, (int) $address->id, $online ? 'Online' : 'COD', $summary['coupon']['code'] ?? null);
        } catch (ValidationException $e) {
            return $this->fail(collect($e->errors())->flatten()->first(), 422);
        } catch (\Throwable $e) {
            report($e);
            return $this->fail('We could not place your order. Please try again.', 500);
        }

        if (!$online) {
            OrderMailer::send($order['id'], 'placed');
            CartRecovery::markRecovered($userId);

            return $this->ok('Your order has been placed successfully.', ['order' => $order], 201);
        }

        try {
            $response = Http::withBasicAuth($key, $secret)->acceptJson()->post('https://api.razorpay.com/v1/orders', [
                'amount' => (int) round($order['total'] * 100),
                'currency' => 'INR',
                'receipt' => 'app_' . $order['id'],
                'notes' => ['legacy_order_id' => (string) $order['id'], 'order_code' => $order['order_code']],
            ]);
        } catch (\Throwable $e) {
            report($e);
            $response = null;
        }
        if (!$response || !$response->successful() || empty($response->json('id'))) {
            $db->table('order_table')->where('id', $order['id'])->update(['status2' => 'Payment Failed']);

            return $this->fail('Could not start the online payment. Please try again or choose COD.', 502);
        }

        $db->table('order_table')->where('id', $order['id'])->update(['razorpay_order_id' => $response->json('id')]);

        return $this->ok('Order created. Complete the payment to confirm it.', [
            'order_id' => (int) $order['id'],
            'order_code' => $order['order_code'],
            'gateway_order_id' => $response->json('id'),
            'amount' => (int) round($order['total'] * 100),
            'currency' => 'INR',
            'key_id' => $key,
            'prefill' => [
                'name' => (string) $address->name,
                'email' => (string) ($address->email ?: $user->email),
                'contact' => (string) $address->mobile,
            ],
        ], 201);
    }

    /**
     * POST /api/update-payment
     *   order_id (our numeric order id)
     *   payment_status = success (default) | failed
     *   success: razorpay_order_id, razorpay_payment_id, razorpay_signature – verified server side
     */
    public function updatePayment(Request $request): JsonResponse
    {
        $data = $this->input($request, [
            'order_id' => ['required', 'integer', 'min:1'],
            'razorpay_order_id' => ['required', 'string', 'max:100'],
            'razorpay_payment_id' => ['required', 'string', 'max:100'],
            'razorpay_signature' => ['required', 'string', 'max:255'],
        ]);
        $userId = (int) $this->user($request)->id;
        $db = $this->db();

        $order = $db->table('order_table')->where('id', $data['order_id'])->where('user_id', (string) $userId)->first();
        if (!$order) {
            return $this->fail('Order not found.', 404);
        }
        if ($order->paymode !== 'Online') {
            return $this->fail('This is not an online payment order.', 422);
        }

        $key = config('services.razorpay.key');
        $secret = config('services.razorpay.secret');
        if (!$key || !$secret) {
            return $this->fail('Online payment is not configured.', 503);
        }
        if (!$order->razorpay_order_id || !hash_equals((string) $order->razorpay_order_id, (string) $data['razorpay_order_id'])) {
            return $this->fail('Order and payment do not match.', 422);
        }

        $expected = hash_hmac('sha256', $data['razorpay_order_id'] . '|' . $data['razorpay_payment_id'], $secret);
        if (!hash_equals($expected, (string) $data['razorpay_signature'])) {
            return $this->fail('Payment signature verification failed.', 422);
        }

        try {
            $paymentResponse = Http::withBasicAuth($key, $secret)->acceptJson()
                ->get('https://api.razorpay.com/v1/payments/' . urlencode($data['razorpay_payment_id']));
            if (!$paymentResponse->successful()) {
                return $this->fail('Could not confirm the payment with Razorpay. Please contact support before retrying.', 502);
            }
            $payment = $paymentResponse->json();
            if (($payment['order_id'] ?? '') !== $data['razorpay_order_id'] || ($payment['status'] ?? '') !== 'captured') {
                return $this->fail('Razorpay has not confirmed a captured payment yet.', 422);
            }

            $result = OrderService::confirmOnlinePayment(
                (int) $order->id,
                (string) $data['razorpay_payment_id'],
                (int) ($payment['amount'] ?? 0)
            );
        } catch (ValidationException $e) {
            return $this->fail(collect($e->errors())->flatten()->first(), 422);
        } catch (\Throwable $e) {
            report($e);
            return $this->fail('Payment was received but the order needs support review. Please contact support with your payment ID.', 500);
        }

        if ($result['notify']) {
            OrderMailer::send((int) $order->id, 'placed');
        }

        return $this->detail($request);
    }

    /**
     * POST /api/razorpay/webhook
     * Server-to-server Razorpay payment notification.
     */
    public function webhook(Request $request): JsonResponse
    {
        $webhookSecret = config('services.razorpay.webhook_secret');

        if (!$webhookSecret) {
            Log::error('Razorpay webhook secret is not configured.');
            return response()->json(['status' => false, 'message' => 'Webhook not configured.'], 503);
        }

        // Verify signature against the exact raw request body.
        $signature = (string) $request->header('X-Razorpay-Signature', '');
        $payload = $request->getContent();

        $expectedSignature = hash_hmac('sha256', $payload, $webhookSecret);

        if (!$signature || !hash_equals($expectedSignature, $signature)) {
            Log::warning('Razorpay webhook signature verification failed.');
            return response()->json(['status' => false, 'message' => 'Invalid webhook signature.'], 400);
        }

        $event = $request->input('event');

        // We process only captured payments.
        if ($event !== 'payment.captured') {
            return response()->json(['status' => true, 'message' => 'Event ignored.']);
        }

        $payment = $request->input('payload.payment.entity');

        if (
            !is_array($payment) ||
            empty($payment['id']) ||
            empty($payment['order_id']) ||
            ($payment['status'] ?? '') !== 'captured'
        ) {
            Log::warning('Razorpay webhook received an invalid payment payload.');
            return response()->json(['status' => false, 'message' => 'Invalid payment payload.'], 400);
        }

        try {
            $db = $this->db();

            $order = $db->table('order_table')
                ->where('razorpay_order_id', $payment['order_id'])
                ->where('paymode', 'Online')
                ->first();

            if (!$order) {
                Log::warning('Razorpay webhook order not found.', [
                    'gateway_order_id' => $payment['order_id'],
                    'payment_id' => $payment['id'],
                ]);

                // A valid event for an unknown order should not be retried endlessly.
                return response()->json(['status' => true, 'message' => 'Order not found; event ignored.']);
            }

            $result = OrderService::confirmOnlinePayment(
                (int) $order->id,
                (string) $payment['id'],
                (int) ($payment['amount'] ?? 0)
            );

            if ($result['notify']) {
                OrderMailer::send((int) $order->id, 'placed');
                CartRecovery::markRecovered((int) $order->user_id);
            }

            return response()->json(['status' => true, 'message' => 'Webhook processed successfully.']);
        } catch (ValidationException $e) {
            Log::warning('Razorpay webhook payment validation failed.', [
                'payment_id' => $payment['id'],
                'errors' => $e->errors(),
            ]);

            return response()->json(['status' => false, 'message' => 'Payment validation failed.'], 400);
        } catch (\Throwable $e) {
            report($e);

            // Non-2xx response allows Razorpay to retry transient failures.
            return response()->json(['status' => false, 'message' => 'Webhook processing failed.'], 500);
        }
    }

    /**
     * POST|GET /api/order-list
     *   status   : all (default) | pending | processing | delivered | cancelled
     *   q        : search by order code
     *   page, per_page (max 50)
     */
    public function list(Request $request): JsonResponse
    {
        $data = $this->input($request, [
            'status' => ['nullable', 'in:all,active,pending,processing,delivered,cancelled'],
            'q' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $userId = (int) $this->user($request)->id;
        $db = $this->db();

        $notCancelled = fn($q) => $q->where(fn($w) => $w->whereNull('o.is_cancelled')->orWhere('o.is_cancelled', '!=', '1'));
        $query = $db->table('order_table as o')->where('o.user_id', (string) $userId);

        if (!empty($data['q'])) {
            $query->where('o.order_id', 'like', '%' . trim($data['q']) . '%');
        }
        match ($data['status'] ?? 'all') {
            'cancelled' => $query->where('o.is_cancelled', '1'),

            'delivered' => $notCancelled($query)
                ->where('o.status', '4'),

            'active' => $notCancelled($query)
                ->whereIn('o.status', ['0', '1', '2', '3']),

            'pending' => $notCancelled($query)
                ->whereIn('o.status', ['0', '1']),

            'processing' => $notCancelled($query)
                ->whereIn('o.status', ['2', '3']),

            default => null,
        };

        $paginator = $query->orderByDesc('o.id')->paginate((int) ($data['per_page'] ?? 10), [
            'o.id',
            'o.order_id',
            'o.amt',
            'o.discount',
            'o.shipping',
            'o.gst',
            'o.date',
            'o.status',
            'o.status2',
            'o.paymode',
            'o.is_cancelled',
        ]);

        $ids = collect($paginator->items())->pluck('id')->map(fn($i) => (string) $i)->all();
        $lines = $ids ? $db->table('cart as c')
            ->leftJoin('stock_table as st', 'st.id', '=', 'c.product_id')
            ->leftJoin('product as p', 'p.id', '=', 'st.product_id')
            ->whereIn('c.order_id', $ids)->where('c.is_cancelled', '0')
            ->orderBy('c.id')
            ->get(['c.order_id', 'c.quantity', 'p.product_name', 'p.product_photo'])->groupBy('order_id') : collect();

        $orders = collect($paginator->items())->map(function ($o) use ($lines) {
            $items = $lines->get((string) $o->id, collect());

            return [
                'id' => (int) $o->id,
                'order_code' => $o->order_id,
                'date' => $o->date,
                'status' => OrderService::statusLabel($o),
                'payment_method' => $o->paymode,
                'item_count' => (int) $items->sum('quantity'),
                'first_item' => $items->first() ? ['name' => $items->first()->product_name, 'image' => $this->imageUrl($items->first()->product_photo)] : null,
                'total' => round((float) $o->amt - (float) $o->discount + (float) $o->shipping + (float) $o->gst, 2),
            ];
        })->values();

        return $this->ok($orders->isEmpty() ? 'No orders found.' : 'Orders fetched successfully.', [
            'orders' => $orders->all(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /** POST|GET /api/order-detail  { order_id } */
    public function detail(Request $request): JsonResponse
    {
        $data = $this->input($request, ['order_id' => ['required', 'integer', 'min:1']]);
        $userId = (int) $this->user($request)->id;
        $db = $this->db();

        $o = $db->table('order_table as o')->leftJoin('address as a', 'a.id', '=', 'o.address_id')
            ->where('o.id', $data['order_id'])->where('o.user_id', (string) $userId)
            ->first([
                'o.*',
                'a.name as r_name',
                'a.mobile as r_mobile',
                'a.email as r_email',
                'a.add1 as r_add1',
                'a.add2 as r_add2',
                'a.city as r_city',
                'a.state_id as r_state',
                'a.zip as r_zip'
            ]);
        if (!$o) {
            return $this->fail('Order not found.', 404);
        }

        $items = $db->table('cart as c')
            ->leftJoin('stock_table as st', 'st.id', '=', 'c.product_id')
            ->leftJoin('product as p', 'p.id', '=', 'st.product_id')
            ->leftJoin('size as sz', 'sz.id', '=', 'st.size_id')
            ->leftJoin('color as cl', 'cl.id', '=', 'st.color_id')
            ->where('c.order_id', (string) $o->id)->where('c.is_cancelled', '0')
            ->orderBy('c.id')
            ->get([
                'c.id',
                'c.quantity',
                'c.amt',
                'p.id as product_id',
                'st.id as stock_id',
                'p.product_name',
                'p.product_photo',
                'sz.size as size_label',
                'cl.name as color_label'
            ])
            ->map(function ($i) {
                $qty = (int) $i->quantity;
                $price = (float) $i->amt;

                return [
                    'product_id' => $i->product_id ? (int) $i->product_id : null,
                    'stock_id' => $i->stock_id ? (int) $i->stock_id : null,
                    'name' => (string) $i->product_name,
                    'image' => $this->imageUrl($i->product_photo),
                    'variant_label' => collect([$i->size_label, $i->color_label])->filter(fn($v) => filled($v))->implode(' · '),
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'line_total' => round($price * $qty, 2),
                ];
            })->values();

        $cancelled = (string) ($o->is_cancelled ?? '0') === '1';
        $level = max(0, min(4, (int) $o->status));
        $timeline = $cancelled
            ? [['key' => 'placed', 'label' => 'Order placed', 'done' => true], ['key' => 'cancelled', 'label' => 'Order cancelled', 'done' => true]]
            : [
                ['key' => 'placed', 'label' => 'Order placed', 'done' => $level >= 1],
                ['key' => 'confirmed', 'label' => 'Confirmed', 'done' => $level >= 2],
                ['key' => 'processing', 'label' => 'Processing', 'done' => $level >= 3],
                ['key' => 'delivered', 'label' => 'Delivered', 'done' => $level >= 4],
            ];

        dd([
    'amt' => $o->amt,
    'gst' => $o->gst,
    'gst_type' => gettype($o->gst),
    'rounded_gst' => round((float) $o->gst, 2),
    'rounded_total' => round(
        (float) $o->amt - (float) $o->discount
        + (float) $o->shipping + (float) $o->gst,
        2
    ),
]);

        return $this->ok('Order fetched successfully.', ['order' => [
            'id' => (int) $o->id,
            'order_code' => $o->order_id,
            'date' => $o->date,
            'status' => OrderService::statusLabel($o),
            'is_cancelled' => $cancelled,
            'timeline' => $timeline,
            'tracking' => [
                'courier' => $o->tracking_courier ?? null,
                'number' => $o->tracking_number ?? null,
                'url' => in_array(strtolower((string) parse_url((string) ($o->tracking_url ?? ''), PHP_URL_SCHEME)), ['http', 'https'], true) ? $o->tracking_url : null,
            ],
            'payment_method' => $o->paymode ?: 'Not specified',
            'payment_status' => $o->status2,
            'payment_reference' => $o->pay_id ?: null,
            'subtotal' => round((float) $o->amt, 2),
            'discount' => round((float) $o->discount, 2),
            'coupon_code' => $o->coopan_code ?: null,
            'shipping' => round((float) $o->shipping, 2),
            'gst' => round((float) $o->gst, 2),
            'total' => round(
                (float) $o->amt - (float) $o->discount
                    + (float) $o->shipping + (float) $o->gst,
                2
            ),
            'address' => [
                'name' => $o->r_name,
                'mobile' => $o->r_mobile,
                'email' => $o->r_email,
                'address1' => $o->r_add1,
                'address2' => $o->r_add2,
                'city' => $o->r_city,
                'state' => $o->r_state,
                'pincode' => $o->r_zip,
            ],
            'items' => $items->all(),
        ]]);
    }
}
