<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Legacy\LegacyProduct;
use App\Models\Legacy\LegacyStock;
use App\Support\CartRecovery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Contracts\View\View;

class CartController extends Controller
{
    public function index(Request $request): View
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
            $stock = 0;

            if (!empty($line['variant_id'])) {
                $variant = LegacyStock::query()
                    ->where('product_id', $product->id)
                    ->where('status', '1')
                    ->find($line['variant_id']);
                $stock = (int) ($variant->stock_left ?? 0);
            } else {
                $stock = (int) LegacyStock::query()
                    ->where('product_id', $product->id)
                    ->where('status', '1')
                    ->sum('stock_left');
            }

            $quantity = (int) $line['quantity'];

            return [
                'key' => $key,
                'product' => $product,
                'variant' => $variant,
                'quantity' => $quantity,
                'stock' => $stock,
                'available' => $stock >= $quantity && (!$line['variant_id'] || $variant !== null),
                'unit_price' => $variant ? (float) $variant->selling_price : (float) $product->selling,
                'line_total' => ($variant ? (float) $variant->selling_price : (float) $product->selling) * $quantity,
                'image' => $product->product_photo,
            ];
        })->filter()->values();

        $subtotal = $lines->sum('line_total');

        return view('storefront.cart.index', compact('lines', 'subtotal'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'variant_id' => ['nullable', 'integer', 'min:1'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10'],
        ]);

        $product = LegacyProduct::query()
            ->where('status', '1')
            ->findOrFail($validated['product_id']);

        $variants = LegacyStock::query()
            ->where('product_id', $product->id)
            ->where('status', '1')
            ->get();

        $variantId = $validated['variant_id'] ?? null;

        if ($variants->isNotEmpty() && !$variantId) {
            return back()->withErrors(['variant_id' => 'Please choose an available option.'])->withInput();
        }

        $variant = null;
        if ($variantId) {
            $variant = LegacyStock::query()
                ->where('product_id', $product->id)
                ->where('status', '1')
                ->find($variantId);

            if (!$variant) {
                return back()->withErrors(['variant_id' => 'The selected option is not valid.'])->withInput();
            }
        }

        $availableStock = $variant
            ? (int) $variant->stock_left
            : (int) $variants->sum('stock_left');

        $key = $product->id . ':' . ($variantId ?: '0');
        $cart = $request->session()->get('cart', []);
        $newQuantity = (int) ($cart[$key]['quantity'] ?? 0) + (int) $validated['quantity'];

        if ($availableStock < 1 || $newQuantity > $availableStock) {
            return back()->withErrors(['quantity' => 'There is not enough stock available for that quantity.'])->withInput();
        }

        $cart[$key] = [
            'product_id' => (int) $product->id,
            'variant_id' => $variantId ? (int) $variantId : null,
            'quantity' => $newQuantity,
        ];

        $request->session()->put('cart', $cart);
        CartRecovery::sync((int) $request->session()->get('legacy_customer_id', 0), $cart);

        return redirect()->route('storefront.cart.index')
            ->with('success', $product->product_name . ' was added to your bag.');
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'item_key' => ['required', 'string', 'max:100'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10'],
        ]);

        $cart = $request->session()->get('cart', []);
        $key = $validated['item_key'];

        if (!isset($cart[$key])) {
            return redirect()->route('storefront.cart.index')->with('error', 'That cart item could not be found.');
        }

        $line = $cart[$key];
        $product = LegacyProduct::query()->where('status', '1')->find($line['product_id']);

        if (!$product) {
            unset($cart[$key]);
            $request->session()->put('cart', $cart);
        CartRecovery::sync((int) $request->session()->get('legacy_customer_id', 0), $cart);
            return redirect()->route('storefront.cart.index')->with('error', 'A product is no longer available and was removed.');
        }

        $stockQuery = LegacyStock::query()->where('product_id', $product->id)->where('status', '1');
        if (!empty($line['variant_id'])) {
            $stockQuery->where('id', $line['variant_id']);
        }
        $availableStock = (int) $stockQuery->sum('stock_left');

        if ($validated['quantity'] > $availableStock) {
            return redirect()->route('storefront.cart.index')
                ->with('error', 'Only ' . $availableStock . ' item(s) are currently available.');
        }

        $cart[$key]['quantity'] = (int) $validated['quantity'];
        $request->session()->put('cart', $cart);
        CartRecovery::sync((int) $request->session()->get('legacy_customer_id', 0), $cart);

        return redirect()->route('storefront.cart.index')->with('success', 'Your bag has been updated.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'item_key' => ['required', 'string', 'max:100'],
        ]);

        $cart = $request->session()->get('cart', []);
        unset($cart[$validated['item_key']]);
        $request->session()->put('cart', $cart);
        CartRecovery::sync((int) $request->session()->get('legacy_customer_id', 0), $cart);

        return redirect()->route('storefront.cart.index')->with('success', 'Item removed from your bag.');
    }

    public function clear(Request $request): RedirectResponse
    {
        $request->session()->forget('cart');
        CartRecovery::sync((int) $request->session()->get('legacy_customer_id', 0), []);

        return redirect()->route('storefront.cart.index')->with('success', 'Your bag is now empty.');
    }
}
