<!doctype html>
<html><body style="margin:0;padding:32px;background:#f7f5f2;font-family:Arial,sans-serif;color:#302a26">
<div style="max-width:560px;margin:auto;background:#fff;padding:32px;border-radius:12px">
    <h2 style="margin-top:0">Your bag is waiting</h2>
    <p>Hi {{ $customerName }},</p>
    <p>You left a few items in your Auran bag. If you are still interested, you can return and continue checkout.</p>
    <ul>@foreach($items as $item)<li>{{ $item['name'] }} × {{ $item['quantity'] }}</li>@endforeach</ul>\n    <p style="margin:28px 0"><a href="{{ $restoreUrl }}" style="display:inline-block;background:#302a26;color:#fff;text-decoration:none;padding:13px 22px;border-radius:7px">Restore my bag</a></p>
    <p style="font-size:12px;color:#887e77">You received this one-time reminder because you opted in to cart reminders. You can turn off future reminders from your cart.</p>
</div></body></html>
