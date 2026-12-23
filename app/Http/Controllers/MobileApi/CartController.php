<?php

namespace App\Http\Controllers\MobileApi;

use App\Support\MobileApi\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends BaseController
{
    /**
     * POST /api/cart
     *   action = add (default) | update | remove | clear | view
     *   add    : product_id, stock_id (option; optional when the product has a single option), quantity (default 1) – quantity is added to what is already in the cart
     *   update : stock_id (or cart_item_id), quantity – sets the quantity (0 removes the line)
     *   remove : stock_id (or cart_item_id)
     *   clear  : empties the cart and removes any coupon
     *   view   : just returns the cart
     * Every action returns the full cart with totals.
     */
    public function cart(Request $request): JsonResponse
    {
        $data = $this->input($request, [
            'action' => ['nullable', 'in:add,update,remove,clear,view'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'stock_id' => ['nullable', 'integer', 'min:1'],
            'cart_item_id' => ['nullable', 'integer', 'min:1'],
            'quantity' => ['nullable', 'integer', 'min:0'],
        ]);

        $action = $request->isMethod('GET')
    ? 'view'
    : ($data['action'] ?? 'add');
        $userId = (int) $this->user($request)->id;
        $db = $this->db();
        $max = (int) config('mobile_api.max_line_quantity');
        $message = 'Cart fetched successfully.';

        if ($action === 'add') {
            if (empty($data['product_id'])) {
                return $this->fail('The product id field is required.');
            }
            $qty = (int) ($data['quantity'] ?? 1);
            if ($qty < 1) {
                return $this->fail('Quantity must be at least 1.');
            }

            $product = $db->table('product')->where('id', $data['product_id'])->where('status', '1')->first();
            if (!$product) {
                return $this->fail('This product is no longer available.', 404);
            }

            $options = $db->table('stock_table')->where('product_id', $product->id)->where('status', '1');
            $stock = null;
            if (!empty($data['stock_id'])) {
                $stock = (clone $options)->where('id', $data['stock_id'])->first();
                if (!$stock) {
                    return $this->fail('The selected option is not available. Please choose another.');
                }
            } else {
                $all = (clone $options)->get();
                if ($all->count() > 1) {
                    return $this->fail('Please choose a size / colour option before adding this item.');
                }
                $stock = $all->first();
            }
            if (!$stock || (int) $stock->stock_left < 1) {
                return $this->fail('Sorry, this item is currently out of stock.');
            }

            $line = $db->table('api_cart_items')->where('user_id', $userId)->where('stock_id', $stock->id)->first();
            $newQty = ($line ? (int) $line->quantity : 0) + $qty;
            if ($newQty > (int) $stock->stock_left) {
                $left = max(0, (int) $stock->stock_left - ($line ? (int) $line->quantity : 0));

                return $this->fail($left > 0 ? "Only {$left} more item(s) can be added." : 'You already have the maximum available quantity in your cart.');
            }
            if ($newQty > $max) {
                return $this->fail("You can order at most {$max} of one item.");
            }

            if ($line) {
                $db->table('api_cart_items')->where('id', $line->id)->update(['quantity' => $newQty, 'updated_at' => now()]);
            } else {
                $db->table('api_cart_items')->insert([
                    'user_id' => $userId, 'product_id' => (int) $product->id, 'stock_id' => (int) $stock->id,
                    'quantity' => $newQty, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $message = $product->product_name . ' added to your cart.';
        } elseif ($action === 'update' || $action === 'remove') {
            $line = $this->findLine($userId, $data);
            if (!$line) {
                return $this->fail('That cart item could not be found.', 404);
            }

            $qty = $action === 'remove' ? 0 : (int) ($data['quantity'] ?? -1);
            if ($qty < 0) {
                return $this->fail('The quantity field is required.');
            }
            if ($qty === 0) {
                $db->table('api_cart_items')->where('id', $line->id)->delete();
                $message = 'Item removed from your cart.';
            } else {
                $stock = $db->table('stock_table')->where('id', $line->stock_id)->where('status', '1')->first();
                $available = $stock ? (int) $stock->stock_left : 0;
                if ($qty > $available) {
                    return $this->fail($available > 0 ? "Only {$available} item(s) are currently available." : 'This item is out of stock.', 422, ['available_stock' => $available]);
                }
                if ($qty > $max) {
                    return $this->fail("You can order at most {$max} of one item.");
                }
                $db->table('api_cart_items')->where('id', $line->id)->update(['quantity' => $qty, 'updated_at' => now()]);
                $message = 'Cart updated.';
            }
        } elseif ($action === 'clear') {
            $db->table('api_cart_items')->where('user_id', $userId)->delete();
            $db->table('api_cart_coupons')->where('user_id', $userId)->delete();
            $message = 'Cart cleared.';
        }

        return $this->ok($message, CartService::summary($userId));
    }

    private function findLine(int $userId, array $data): ?object
    {
        $query = $this->db()->table('api_cart_items')->where('user_id', $userId);
        if (!empty($data['cart_item_id'])) {
            $query->where('id', $data['cart_item_id']);
        } elseif (!empty($data['stock_id'])) {
            $query->where('stock_id', $data['stock_id']);
        } else {
            return null;
        }

        return $query->first();
    }
}
