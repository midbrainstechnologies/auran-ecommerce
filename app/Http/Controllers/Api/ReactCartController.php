<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Legacy\LegacyProduct;
use App\Models\Legacy\LegacyStock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Support\CartRecovery;

class ReactCartController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $cart = $request->session()->get('cart', []);

        $lines = collect($cart)->map(function (array $line, string $key) {
            $product = LegacyProduct::query()
                ->where('status', '1')
                ->find($line['product_id']);

            if (!$product) {
                return null;
            }

            $variant = null;
            $variantLabel = null;
            if (!empty($line['variant_id'])) {
                $variant = LegacyStock::query()
                    ->where('product_id', $product->id)
                    ->where('status', '1')
                    ->find($line['variant_id']);
                $stock = (int) ($variant->stock_left ?? 0);
                if ($variant) {
                    $lookup = DB::connection('mysql')->table('stock_table as st')
                        ->leftJoin('size as sz', 'sz.id', '=', 'st.size_id')
                        ->leftJoin('color as cl', 'cl.id', '=', 'st.color_id')
                        ->where('st.id', $variant->id)
                        ->first(['sz.size as size_label', 'cl.name as color_label']);
                    $parts = [];
                    if (!empty($lookup?->size_label) && strtolower(trim($lookup->size_label)) !== 'free size') $parts[] = 'Size ' . trim($lookup->size_label);
                    if (!empty($lookup?->color_label)) $parts[] = trim($lookup->color_label);
                    $variantLabel = $parts ? implode(' · ', $parts) : 'One size';
                }
            } else {
                $stock = (int) LegacyStock::query()
                    ->where('product_id', $product->id)
                    ->where('status', '1')
                    ->sum('stock_left');
            }

            $quantity = (int) ($line['quantity'] ?? 0);
            $price = $variant
                ? (float) $variant->selling_price
                : (is_numeric($product->selling) ? (float) $product->selling : 0);
            $photo = trim((string) $product->product_photo);
            $image = $photo === '' ? null : (
                preg_match('/^https?:\\/\\//i', $photo)
                    ? $photo
                    : asset(ltrim($photo, '/'))
            );

            return [
                'key' => $key,
                'product_id' => (int) $product->id,
                'variant_id' => $variant ? (int) $variant->id : null,
                'name' => (string) $product->product_name,
                'variant_label' => $variantLabel,
                'image' => $image,
                'url' => route('storefront.products.show', $product->id),
                'quantity' => $quantity,
                'stock' => $stock,
                'available' => $stock >= $quantity && (empty($line['variant_id']) || $variant !== null),
                'unit_price' => $price,
                'line_total' => $price * $quantity,
            ];
        })->filter()->values();

        $customerId = (int) $request->session()->get('legacy_customer_id', 0);
        CartRecovery::sync($customerId, $cart);
        $recovery = $customerId ? DB::connection('mysql')->table('cart_recovery_carts')->where('user_id', $customerId)->first() : null;

        return response()->json([
            'items' => $lines,
            'subtotal' => $lines->sum('line_total'),
            'item_count' => $lines->sum('quantity'),
            'is_empty' => $lines->isEmpty(),
            'customer_authenticated' => $customerId > 0,
            'recovery_consent' => $recovery && $recovery->consented_at !== null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'variant_id' => ['nullable', 'integer', 'min:1'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10'],
        ]);

        $product = LegacyProduct::query()->where('status', '1')->find($validated['product_id']);
        if (!$product) {
            return response()->json(['message' => 'This product is no longer available. Please refresh the page.'], 404);
        }

        $variants = LegacyStock::query()->where('product_id', $product->id)->where('status', '1');
        $hasVariants = (clone $variants)->exists();
        $variantId = $validated['variant_id'] ?? null;

        if ($hasVariants && !$variantId) {
            return response()->json(['message' => 'Please choose a size and metal colour before adding this item.'], 422);
        }

        $variant = null;
        if ($variantId) {
            $variant = (clone $variants)->where('id', $variantId)->first();
            if (!$variant) {
                return response()->json(['message' => 'The selected size or colour is not available. Please choose another option.'], 422);
            }
        }

        $availableStock = $variant
            ? (int) $variant->stock_left
            : (int) (clone $variants)->sum('stock_left');

        $key = $product->id . ':' . ($variantId ?: '0');
        $cart = $request->session()->get('cart', []);
        $existingQuantity = (int) ($cart[$key]['quantity'] ?? 0);
        $requestedQuantity = (int) $validated['quantity'];
        $requestedTotal = $existingQuantity + $requestedQuantity;
        $allowPartial = $request->boolean('allow_partial');
        $remainingStock = max(0, $availableStock - $existingQuantity);

        if ($availableStock < 1 || $remainingStock < 1) {
            return response()->json([
                'message' => $availableStock < 1
                    ? 'Sorry, this option is currently out of stock.'
                    : 'You already have the maximum available quantity in your bag.',
                'available_stock' => $availableStock,
                'remaining_stock' => $remainingStock,
                'added_quantity' => 0,
            ], 422);
        }

        $quantityToAdd = $requestedQuantity;
        $wasLimited = false;
        if ($requestedTotal > $availableStock) {
            if (!$allowPartial) {
                return response()->json([
                    'message' => $existingQuantity > 0
                        ? "You already have {$existingQuantity} in your bag. Only {$remainingStock} more item(s) can be added."
                        : "Only {$availableStock} item(s) are currently available.",
                    'available_stock' => $availableStock,
                    'remaining_stock' => $remainingStock,
                    'added_quantity' => 0,
                ], 422);
            }

            $quantityToAdd = $remainingStock;
            $wasLimited = true;
        }

        $cart[$key] = [
            'product_id' => (int) $product->id,
            'variant_id' => $variantId ? (int) $variantId : null,
            'quantity' => $existingQuantity + $quantityToAdd,
        ];
        $request->session()->put('cart', $cart);
        CartRecovery::sync((int) $request->session()->get('legacy_customer_id', 0), $cart);

        $response = $this->index($request)->getData(true);
        return response()->json($response + [
            'message' => $product->product_name . ' added to your bag.',
            'added_quantity' => $quantityToAdd,
            'requested_quantity' => $requestedQuantity,
            'was_limited' => $wasLimited,
            'available_stock' => $availableStock,
            'remaining_stock' => max(0, $remainingStock - $quantityToAdd),
        ]);
    }

    public function update(Request $request, string $key): JsonResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:10'],
        ]);

        $cart = $request->session()->get('cart', []);

        if (!isset($cart[$key])) {
            return response()->json(['message' => 'That cart item could not be found.'], 404);
        }

        $line = $cart[$key];
        $product = LegacyProduct::query()
            ->where('status', '1')
            ->find($line['product_id']);

        if (!$product) {
            unset($cart[$key]);
            $request->session()->put('cart', $cart);
        CartRecovery::sync((int) $request->session()->get('legacy_customer_id', 0), $cart);

            return response()->json([
                'message' => 'This product is no longer available and was removed from your bag.',
            ], 422);
        }

        $stockQuery = LegacyStock::query()->where('product_id', $product->id)->where('status', '1');

        if (!empty($line['variant_id'])) {
            $stockQuery->where('id', $line['variant_id']);
        }

        $availableStock = (int) $stockQuery->sum('stock_left');

        if ($validated['quantity'] > $availableStock) {
            return response()->json([
                'message' => "Only {$availableStock} item(s) are currently available.",
                'available_stock' => $availableStock,
            ], 422);
        }

        $cart[$key]['quantity'] = (int) $validated['quantity'];
        $request->session()->put('cart', $cart);
        CartRecovery::sync((int) $request->session()->get('legacy_customer_id', 0), $cart);

        return $this->index($request);
    }

    public function destroy(Request $request, string $key): JsonResponse
    {
        $cart = $request->session()->get('cart', []);

        if (!array_key_exists($key, $cart)) {
            return response()->json(['message' => 'That cart item could not be found.'], 404);
        }

        unset($cart[$key]);
        $request->session()->put('cart', $cart);
        CartRecovery::sync((int) $request->session()->get('legacy_customer_id', 0), $cart);

        return $this->index($request);
    }


    public function recoveryConsent(Request $request): JsonResponse
    {
        $customerId = (int) $request->session()->get('legacy_customer_id', 0);
        if ($customerId < 1) return response()->json(['message' => 'Please sign in first.'], 401);

        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        CartRecovery::setConsent($customerId, $request->session()->get('cart', []), (bool) $data['enabled']);

        return response()->json([
            'message' => $data['enabled'] ? 'Cart reminder enabled.' : 'Cart reminder disabled.',
            'enabled' => (bool) $data['enabled'],
        ]);
    }
}
