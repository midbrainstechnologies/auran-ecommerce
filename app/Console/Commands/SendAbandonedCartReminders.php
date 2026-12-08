<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendAbandonedCartReminders extends Command
{
    protected $signature = 'cart-recovery:send';
    protected $description = 'Send one opted-in abandoned cart reminder after 60 minutes of inactivity';

    public function handle(): int
    {
        if (config('mail.default') === 'log') {
            $this->warn('Mail is configured to use the log driver. Configure SMTP before sending cart reminders.');
            return self::SUCCESS;
        }

        $db = DB::connection('mysql');
        $due = $db->table('cart_recovery_carts as c')
            ->join('user as u', 'u.id', '=', 'c.user_id')
            ->whereNotNull('c.consented_at')
            ->whereNull('c.reminder_sent_at')
            ->whereNull('c.recovered_at')
            ->where('c.last_activity_at', '<=', now()->subMinutes(60))
            ->where('u.typ', '3')->where('u.status', '1')
            ->whereNotNull('u.email')->where('u.email', '!=', '')
            ->select('c.*', 'u.email', 'u.name')->limit(100)->get();

        foreach ($due as $cart) {
            try {
                $items = json_decode($cart->cart_payload, true) ?: [];
                if (!$items) continue;
                $items = collect($items)->map(function ($item) use ($db) {
                    $product = $db->table('product')->where('id', (int) ($item['product_id'] ?? 0))->first(['product_name']);
                    return ['name' => $product->product_name ?? 'Product', 'quantity' => (int) ($item['quantity'] ?? 0)];
                })->all();
                $url = route('cart-recovery.restore', ['token' => $cart->token]);
                Mail::send('emails.carts.abandoned', [
                    'customerName' => $cart->name ?: 'there',
                    'items' => $items,
                    'restoreUrl' => $url,
                ], function ($message) use ($cart) {
                    $message->to($cart->email, $cart->name ?: 'Customer')
                        ->subject('Your bag is waiting');
                });
                $db->table('cart_recovery_carts')->where('id', $cart->id)
                    ->whereNull('reminder_sent_at')->update(['reminder_sent_at' => now(), 'updated_at' => now()]);
            } catch (Throwable $e) {
                Log::warning('Abandoned cart reminder failed', ['cart_id' => $cart->id, 'error' => $e->getMessage()]);
            }
        }

        $this->info('Processed '.$due->count().' eligible abandoned cart(s).');
        return self::SUCCESS;
    }
}
