<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;background:#f7f5f1;color:#29251f;font-family:Arial,sans-serif;line-height:1.55;">
    <div style="max-width:640px;margin:32px auto;padding:0 16px;">
        <div style="background:#fff;border:1px solid #eee7dd;border-radius:12px;padding:28px;">
            <p style="margin:0 0 8px;color:#9a7954;font-size:12px;letter-spacing:2px;font-weight:bold;">Midbrains Ecommerce</p>
            <h1 style="font-size:24px;margin:0 0 12px;">{{ $heading }}</h1>
            <p style="margin:0 0 22px;">Hello {{ $recipient }},</p>
            @if($event === 'placed')
                <p>Thank you for shopping with us. Your order has been placed successfully.</p>
            @elseif($event === 'shipped')
                <p>Good news — your order is on its way.</p>
            @elseif($event === 'delivered')
                <p>Your order has been marked as delivered. We hope you enjoy your purchase.</p>
            @elseif($event === 'cancelled')
                <p>Your order has been cancelled. If you have questions about a refund, please contact our support team.</p>
            @else
                <p>There's an update to your order. You can find the latest details below.</p>
            @endif

            <div style="background:#faf8f4;border-radius:8px;padding:14px 16px;margin:20px 0;">
                <div><strong>Order:</strong> {{ $order->order_id ?: ('#'.$order->id) }}</div>
                <div><strong>Date:</strong> {{ $order->date ? \Illuminate\Support\Carbon::parse($order->date)->format('d M Y') : '—' }}</div>
                <div><strong>Status:</strong> {{ $heading }}</div>
                <div><strong>Payment:</strong> {{ $order->paymode ?: '—' }} · {{ $order->status2 ?: '—' }}</div>
            </div>

            @if($event === 'shipped' && ($order->tracking_number || $order->tracking_courier))
                <h3 style="font-size:16px;margin:22px 0 8px;">Shipment details</h3>
                @if($order->tracking_courier)<p style="margin:3px 0;"><strong>Courier:</strong> {{ $order->tracking_courier }}</p>@endif
                @if($order->tracking_number)<p style="margin:3px 0;"><strong>Tracking number:</strong> {{ $order->tracking_number }}</p>@endif
                @if($order->tracking_url)<p style="margin:8px 0;"><a href="{{ $order->tracking_url }}" style="color:#8a633e;">Track your shipment</a></p>@endif
            @endif

            @if($event === 'cancelled' && ($note || $order->customer_cancel_reason))
                <p><strong>Reason:</strong> {{ $note ?: $order->customer_cancel_reason }}</p>
            @elseif($note)
                <p><strong>Update:</strong> {{ $note }}</p>
            @endif

            @if(count($items))
                <h3 style="font-size:16px;margin:24px 0 8px;">Order summary</h3>
                <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;">
                    @foreach($items as $item)
                        <tr>
                            <td style="padding:9px 0;border-bottom:1px solid #eee7dd;">
                                <strong>{{ $item['name'] }}</strong>
                                @if($item['variant'])<br><small style="color:#777;">{{ $item['variant'] }}</small>@endif
                                <br><small>Qty: {{ $item['quantity'] }} × ₹{{ number_format($item['unit_price'], 2) }}</small>
                            </td>
                            <td align="right" style="padding:9px 0;border-bottom:1px solid #eee7dd;white-space:nowrap;">₹{{ number_format($item['line_total'], 2) }}</td>
                        </tr>
                    @endforeach
                </table>
                <p style="text-align:right;font-size:18px;"><strong>Total: ₹{{ number_format($total, 2) }}</strong></p>
            @endif

            <p style="margin:26px 0 0;">Thank you,<br><strong>Team Midbrains Ecommerce</strong></p>
        </div>
        <p style="font-size:11px;color:#888;text-align:center;margin:14px 0;">This is an automated order update. Please do not reply directly to this email.</p>
    </div>
</body>
</html>
