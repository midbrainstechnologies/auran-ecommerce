<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CartRecovery
{
    public static function sync(int $customerId, array $cart): void
    {
        if ($customerId < 1) {
            return;
        }

        $db = DB::connection('mysql');

        if (empty($cart)) {
            $db->table('cart_recovery_carts')
                ->where('user_id', $customerId)
                ->whereNull('recovered_at')
                ->update([
                    'cart_payload' => json_encode([]),
                    'last_activity_at' => now(),
                    'reminder_sent_at' => null,
                    'updated_at' => now(),
                ]);

            return;
        }

        $existing = $db->table('cart_recovery_carts')
            ->where('user_id', $customerId)
            ->first();

        $values = [
            'cart_payload' => json_encode($cart),
            'last_activity_at' => now(),
            'reminder_sent_at' => null,
            'recovered_at' => null,
            'updated_at' => now(),
        ];

        if ($existing) {
            $db->table('cart_recovery_carts')
                ->where('id', $existing->id)
                ->update($values);
        } else {
            $db->table('cart_recovery_carts')->insert($values + [
                'user_id' => $customerId,
                'token' => Str::random(64),
                'consented_at' => null,
                'created_at' => now(),
            ]);
        }
    }

    public static function setConsent(int $customerId, array $cart, bool $enabled): void
    {
        self::sync($customerId, $cart);

        $db = DB::connection('mysql');
        $row = $db->table('cart_recovery_carts')
            ->where('user_id', $customerId)
            ->first();

        if (!$row) {
            return;
        }

        $db->table('cart_recovery_carts')
            ->where('id', $row->id)
            ->update([
                'consented_at' => $enabled ? now() : null,
                'reminder_sent_at' => null,
                'updated_at' => now(),
            ]);
    }

    /**
     * Mark the customer's current recovery snapshot as completed after checkout.
     * The account ID is the canonical legacy user.id, never the delivery mobile.
     */
    public static function markRecovered(int $customerId): void
    {
        if ($customerId < 1) {
            return;
        }

        DB::connection('mysql')
            ->table('cart_recovery_carts')
            ->where('user_id', $customerId)
            ->whereNull('recovered_at')
            ->update([
                'recovered_at' => now(),
                'updated_at' => now(),
            ]);
    }
}
