<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class OrderMailer
{
    /**
     * Send a customer-facing order email. Mail failures are logged and never
     * allowed to interrupt checkout or an admin order update.
     */
    public static function send(int $orderId, string $event, ?string $note = null): bool
    {
        try {
            $db = DB::connection();
            $order = $db->table('order_table as o')
                ->leftJoin('address as a', 'a.id', '=', 'o.address_id')
                ->leftJoin('user as u', function ($join) {
                    $join->on('u.id', '=', 'o.user_id')->where('u.typ', '=', '3');
                })
                ->where('o.id', $orderId)
                ->first([
                    'o.id', 'o.order_id', 'o.amt', 'o.discount', 'o.shipping', 'o.gst',
                    'o.date', 'o.status', 'o.status2', 'o.paymode', 'o.tracking_courier',
                    'o.tracking_number', 'o.tracking_url', 'o.shipped_at', 'o.delivered_on',
                    'o.customer_cancel_reason', 'a.name as recipient_name', 'a.email as address_email',
                    'a.add1', 'a.add2', 'a.city', 'a.state_id', 'a.zip', 'u.name as account_name',
                    'u.email as account_email',
                ]);

            if (!$order) return false;

            $to = trim((string) ($order->address_email ?: $order->account_email));
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                Log::info('Order email skipped: customer has no valid email address.', ['order_id' => $orderId, 'event' => $event]);
                return false;
            }

            $items = $db->table('cart as c')
                ->leftJoin('stock_table as st', 'st.id', '=', 'c.product_id')
                ->leftJoin('product as p', 'p.id', '=', 'st.product_id')
                ->leftJoin('size as sz', 'sz.id', '=', 'st.size_id')
                ->leftJoin('color as cl', 'cl.id', '=', 'st.color_id')
                ->where('c.order_id', (string) $orderId)
                ->select('p.product_name', 'c.quantity', 'c.amt', 'sz.size as size_label', 'cl.name as color_label')
                ->get()
                ->map(function ($item) {
                    $variant = collect([$item->size_label, $item->color_label])->filter()->implode(' · ');
                    return [
                        'name' => $item->product_name ?: 'Product',
                        'variant' => $variant,
                        'quantity' => (int) $item->quantity,
                        'unit_price' => (float) $item->amt,
                        'line_total' => (float) $item->amt * (int) $item->quantity,
                    ];
                })->all();

            $labels = [
                'placed' => 'Order confirmed',
                'processing' => 'Your order is being processed',
                'shipped' => 'Your order has been shipped',
                'delivered' => 'Your order has been delivered',
                'cancelled' => 'Your order has been cancelled',
            ];
            $payload = [
                'event' => $event,
                'heading' => $labels[$event] ?? 'Order update',
                'order' => $order,
                'items' => $items,
                'note' => $note,
                'total' => (float) $order->amt - (float) $order->discount + (float) $order->shipping + (float) $order->gst,
                'recipient' => $order->recipient_name ?: $order->account_name ?: 'Customer',
            ];

            Mail::send('emails.orders.notification', $payload, function ($message) use ($to, $order, $payload) {
                $message->to($to, $payload['recipient'])
                    ->subject($payload['heading'] . ' — ' . ($order->order_id ?: ('Order #' . $order->id)));
            });

            return true;
        } catch (Throwable $exception) {
            report($exception);
            Log::warning('Order notification email failed.', [
                'order_id' => $orderId,
                'event' => $event,
                'error' => $exception->getMessage(),
            ]);
            return false;
        }
    }
}
