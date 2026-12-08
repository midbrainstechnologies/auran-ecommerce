<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

class AbandonedCartController extends Controller
{
    public function index()
    {
        $carts = DB::connection('mysql')->table('cart_recovery_carts as c')
            ->join('user as u', 'u.id', '=', 'c.user_id')
            ->whereNull('c.recovered_at')->whereRaw('JSON_LENGTH(c.cart_payload) > 0')
            ->orderByDesc('c.last_activity_at')
            ->select('c.*', 'u.name as customer_name', 'u.email as customer_email')
            ->paginate(20)->through(function ($cart) {
                $cart->items = collect(json_decode($cart->cart_payload, true) ?: [])->map(function ($item) {
                    $product = DB::connection('mysql')->table('product')
                        ->where('id', (int) ($item['product_id'] ?? 0))->value('product_name');
                    return ['name' => $product ?: 'Product', 'quantity' => (int) ($item['quantity'] ?? 0)];
                });
                return $cart;
            });

        return view('admin.abandoned-carts.index', compact('carts'));
    }
}
