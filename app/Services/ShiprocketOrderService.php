<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
use RuntimeException;

class ShiprocketOrderService
{
    public function __construct(
        private ShiprocketService $shiprocket
    ) {}

    public function createOrder(int $orderId, bool $dryRun = false): bool|array
    {
        $db = DB::connection();

        try {
            $order = $db->table('order_table')
                ->where('id', $orderId)
                ->first();

            if (!$order) {
                throw new RuntimeException('Auran order not found.');
            }

            // Only confirmed orders can be sent to Shiprocket.
            if (
                (string) $order->status !== '1' ||
                (string) $order->status2 !== 'Success'
            ) {
                throw new RuntimeException('Order is not confirmed or paid.');
            }

            // Prevent duplicate Shiprocket orders.
            if (!empty($order->shiprocket_order_id)) {
                return true;
            }

            $address = $db->table('address as a')
                ->leftJoin('state as s', function ($join) {
                    $join->on('s.id', '=', 'a.state_id')
                        ->orOn('s.name', '=', 'a.state_id');
                })
                ->where('a.id', $order->address_id)
                ->select([
                    'a.name',
                    'a.mobile',
                    'a.email',
                    'a.add1',
                    'a.add2',
                    'a.city',
                    'a.zip',
                    'a.state_id',
                    's.name as state_name',
                ])
                ->first();

            $customer = $db->table('user')
                ->where('id', $order->user_id)
                ->select(['name', 'email', 'mobile'])
                ->first();

            if (!$address) {
                throw new RuntimeException('Delivery address not found.');
            }

            $phone = preg_replace('/\D+/', '', (string) $address->mobile);

            if (strlen($phone) !== 10 || !preg_match('/^[6-9][0-9]{9}$/', $phone)) {
                throw new RuntimeException('Invalid delivery mobile number.');
            }

            $email = filter_var($address->email, FILTER_VALIDATE_EMAIL)
                ? $address->email
                : ($customer && filter_var($customer->email, FILTER_VALIDATE_EMAIL)
                    ? $customer->email
                    : config('mail.from.address'));

            if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('A valid billing email is required.');
            }

            $addressLine = trim(
                trim((string) $address->add1) . ' ' .
                    trim((string) $address->add2)
            );

            if (
                !$addressLine ||
                !$address->city ||
                !(trim((string) ($address->state_name ?: $address->state_id))) ||
                !$address->zip
            ) {
                throw new RuntimeException('Delivery address is incomplete.');
            }

            // cart.product_id stores stock_table.id.
            // Group by product so different variants share one Shiprocket SKU.
            $lines = $db->table('cart as c')
                ->join('stock_table as st', 'st.id', '=', 'c.product_id')
                ->join('product as p', 'p.id', '=', 'st.product_id')
                ->where('c.order_id', (string) $orderId)
                ->where('c.is_cancelled', '0')
                ->select([
                    'c.product_id as stock_id',
                    'c.quantity',
                    'c.amt',
                    'p.id as product_id',
                    'p.product_name',
                    'p.temp_id',
                ])
                ->get();

            if ($lines->isEmpty()) {
                throw new RuntimeException('No order items found.');
            }

            $groupedLines = $lines->groupBy('product_id');
            $items = [];
            $usedSkus = [];

            foreach ($groupedLines as $productId => $productLines) {
                $first = $productLines->first();

                $quantity = (int) $productLines->sum(
                    fn($line) => (int) $line->quantity
                );

                $lineTotal = (float) $productLines->sum(
                    fn($line) => (float) $line->amt * (int) $line->quantity
                );

                $sku = trim((string) $first->temp_id);

                if ($quantity < 1 || $sku === '') {
                    throw new RuntimeException(
                        "Missing SKU or invalid quantity for {$first->product_name}."
                    );
                }

                // Shiprocket requires unique SKUs within an order.
                if (isset($usedSkus[$sku])) {
                    throw new RuntimeException(
                        "Duplicate product SKU found in order: {$sku}."
                    );
                }

                $usedSkus[$sku] = true;

                $items[] = [
                    'name' => (string) $first->product_name,
                    'selling_price' => round($lineTotal / $quantity, 2),
                    'sku' => $sku,
                    'units' => $quantity,
                ];
            }

            if (empty($items)) {
                throw new RuntimeException('No valid order items found.');
            }


            $customerName = trim((string) $address->name);

            if (
                $customerName === '' ||
                strtoupper($customerName) === 'NONAME'
            ) {
                $customerName = trim((string) ($customer->name ?? ''));
            }

            if (
                $customerName === '' ||
                strtoupper($customerName) === 'NONAME'
            ) {
                $customerName = 'Customer';
            }

            $nameParts = preg_split('/\s+/', $customerName, 2);

            $firstName = $nameParts[0] ?: 'Customer';
            $lastName = $nameParts[1] ?? '';


            // Shiprocket order IDs should not contain Auran's leading #.
            $externalOrderId = preg_replace(
                '/[^A-Za-z0-9_-]/',
                '',
                (string) $order->order_id
            );

            if (!$externalOrderId || strlen($externalOrderId) > 50) {
                throw new RuntimeException('Invalid Auran order reference.');
            }

            // Check whether Shiprocket already has this Auran order.
            $lookup = $this->shiprocket->findOrderByChannelOrderId(
                $externalOrderId
            );

            if (!$lookup->successful()) {
                throw new RuntimeException(
                    'Shiprocket order lookup failed: HTTP ' .
                        $lookup->status() . ' - ' .
                        substr($lookup->body(), 0, 1500)
                );
            }

            $existingOrders = $lookup->json('data', []);

            foreach ($existingOrders as $existingOrder) {
                if (
                    (string) ($existingOrder['channel_order_id'] ?? '') ===
                    $externalOrderId
                ) {
                    $this->saveShiprocketOrder($orderId, $existingOrder);

                    return true;
                }
            }

            $package = config('services.shiprocket.package');

            $weight = (float) ($package['weight'] ?? 0);
            $length = (float) ($package['length'] ?? 0);
            $breadth = (float) ($package['breadth'] ?? 0);
            $height = (float) ($package['height'] ?? 0);

            if (
                $weight <= 0 || $weight > 1000 ||
                $length < 0.5 || $breadth < 0.5 || $height < 0.5
            ) {
                throw new RuntimeException('Invalid Shiprocket package dimensions or weight.');
            }

            // Read the same GST rate used by Auran checkout.
            $gstRule = DB::connection()
                ->table('gst')
                ->where('igst', '!=', '')
                ->first();

            $gstRate = $gstRule && is_numeric($gstRule->igst)
                ? (float) $gstRule->igst
                : 0;

            // Original product subtotal before coupon discount, excluding GST.
            $originalItemsSubtotal = array_sum(
                array_map(
                    fn($item) => (float) $item['selling_price'] * (int) $item['units'],
                    $items
                )
            );

            $discount = min(
                max(0, (float) $order->discount),
                $originalItemsSubtotal
            );

            // Shiprocket requires each unit selling price to include GST.
            foreach ($items as &$item) {
                $item['selling_price'] = round(
                    (float) $item['selling_price'] * (1 + ($gstRate / 100)),
                    2
                );

                $item['tax'] = $gstRate;
            }

            unset($item);

            // Auran's saved order amounts are authoritative.
            // Product subtotal after discount, including GST.
            $shiprocketSubtotal = round(
                max(0, (float) $order->amt - $discount) +
                    (float) $order->gst,
                2
            );

            // Total discount including the GST reduction caused by the coupon.
            $originalGrossAmount = $originalItemsSubtotal * (1 + ($gstRate / 100));

            $shiprocketDiscount = round(
                max(0, $originalGrossAmount - $shiprocketSubtotal),
                2
            );

            $payload = [
                'order_id' => $externalOrderId,
                'order_date' => now()->format('Y-m-d H:i'),
                'pickup_location' => config('services.shiprocket.pickup_location'),

                'billing_customer_name' => $firstName,
                'billing_last_name' => $lastName,
                'billing_address' => $addressLine,
                'billing_city' => (string) $address->city,
                'billing_country' => 'India',
                'billing_state' => trim((string) ($address->state_name ?: $address->state_id)),
                'billing_pincode' => (string) $address->zip,
                'billing_email' => $email,
                'billing_phone' => $phone,

                'shipping_is_billing' => true,

                'order_items' => $items,
                'payment_method' => strtoupper((string) $order->paymode) === 'COD'
                    ? 'COD'
                    : 'Prepaid',

                'sub_total' => $shiprocketSubtotal,
                'shipping_charges' => (float) $order->shipping,
                'cod_charges' => 0,
                'total_discount' => $shiprocketDiscount,

                'length' => $length,
                'breadth' => $breadth,
                'height' => $height,
                'weight' => $weight,

                'app_order_id' => (string) $order->id,
            ];

            if ($dryRun) {
                return $payload;
            }

            $response = $this->shiprocket->request(
                'POST',
                'orders/create/adhoc',
                $payload
            );

            if (!$response->successful() || !$response->json('order_id')) {
                throw new RuntimeException(
                    'Shiprocket order creation failed: HTTP ' .
                        $response->status() . ' - ' .
                        substr($response->body(), 0, 1500)
                );
            }

            $responseData = $response->json();

            $this->saveShiprocketOrder($orderId, $responseData);

            return true;
        } catch (Throwable $exception) {
            $db->table('order_table')
                ->where('id', $orderId)
                ->update([
                    'shiprocket_status' => 'FAILED',
                    'shiprocket_error' => substr($exception->getMessage(), 0, 5000),
                ]);

            Log::error('Shiprocket order sync failed.', [
                'auran_order_id' => $orderId,
                'error' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    private function saveShiprocketOrder(int $orderId, array $data): void
    {
        $this->dbUpdateShiprocketOrder($orderId, [
            'shiprocket_order_id' => isset($data['id'])
                ? (string) $data['id']
                : (isset($data['order_id']) ? (string) $data['order_id'] : null),

            'shiprocket_shipment_id' => isset($data['shipments'][0]['id'])
                ? (string) $data['shipments'][0]['id']
                : (isset($data['shipment_id']) ? (string) $data['shipment_id'] : null),

            'shiprocket_awb_code' => $data['shipments'][0]['awb']
                ?? $data['awb_code']
                ?? null,

            'shiprocket_courier_company_id' =>
            $data['shipments'][0]['courier_id']
                ?? $data['courier_company_id']
                ?? null,

            'shiprocket_courier_name' =>
            $data['shipments'][0]['courier']
                ?? $data['courier_name']
                ?? null,

            'shiprocket_status' => $data['status'] ?? 'NEW',
            'shiprocket_synced_at' => now(),
            'shiprocket_error' => null,
        ]);
    }

    private function dbUpdateShiprocketOrder(int $orderId, array $values): void
    {
        DB::connection()
            ->table('order_table')
            ->where('id', $orderId)
            ->update($values);
    }
}
