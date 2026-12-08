<?php

namespace App\Http\Controllers\MobileApi;

use App\Support\MobileApi\Catalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WishlistController extends BaseController
{
    /**
     * POST /api/wishlist
     *   action = add (default) | remove | toggle | list
     *   product_id (required for add/remove/toggle), stock_id (optional product option)
     */
    public function wishlist(Request $request): JsonResponse
    {
        $data = $this->input($request, [
            'action' => ['nullable', 'in:add,remove,toggle,list'],
            'product_id' => ['required_unless:action,list', 'nullable', 'integer', 'min:1'],
            'stock_id' => ['nullable', 'integer', 'min:0'],
        ]);
        $action = $data['action'] ?? 'add';
        $userId = (int) $this->user($request)->id;
        $db = $this->db();

        if ($action === 'list') {
            return $this->ok('Wishlist fetched successfully.', $this->items($userId));
        }

        $productId = (int) $data['product_id'];
        $stockId = (int) ($data['stock_id'] ?? 0);
        $existing = $db->table('wishlist')->where('user_id', $userId)->where('product_id', $productId)->where('stock_id', $stockId);

        if ($action === 'toggle') {
            $action = (clone $existing)->exists() ? 'remove' : 'add';
        }

        if ($action === 'remove') {
            $deleted = $existing->delete();

            return $deleted
                ? $this->ok('Removed from your wishlist.', ['is_wishlisted' => false] + $this->items($userId))
                : $this->fail('This item is not in your wishlist.', 404);
        }

        if (!$db->table('product')->where('id', $productId)->where('status', '1')->exists()) {
            return $this->fail('This product is no longer available.', 404);
        }
        if ($stockId > 0 && !$db->table('stock_table')->where('id', $stockId)->where('product_id', $productId)->where('status', '1')->exists()) {
            return $this->fail('This product option is no longer available.', 422);
        }

        $already = (clone $existing)->exists();
        if (!$already) {
            $db->table('wishlist')->insert(['user_id' => $userId, 'product_id' => $productId, 'stock_id' => $stockId, 'date' => now()]);
        }

        return $this->ok($already ? 'This item is already in your wishlist.' : 'Added to your wishlist.', ['is_wishlisted' => true] + $this->items($userId));
    }

    private function items(int $userId): array
    {
        $rows = $this->db()->table('wishlist as w')
            ->join('product as p', 'p.id', '=', 'w.product_id')
            ->where('w.user_id', $userId)->where('p.status', '1')
            ->orderByDesc('w.id')
            ->get(['w.id as wishlist_id', 'w.stock_id', 'p.id', 'p.product_name', 'p.product_photo', 'p.mrp', 'p.selling',
                'p.is_featured', 'p.is_bestseller', 'p.is_new']);

        $cards = Catalog::cards($rows, $userId);
        $items = [];
        foreach ($rows as $i => $row) {
            $items[] = $cards[$i] + ['wishlist_id' => (int) $row->wishlist_id, 'stock_id' => (int) $row->stock_id ?: null];
        }

        return ['count' => count($items), 'items' => $items];
    }
}
