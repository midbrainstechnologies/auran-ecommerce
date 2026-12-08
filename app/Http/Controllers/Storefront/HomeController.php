<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Legacy\LegacyProduct;
use Illuminate\Contracts\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        $products = LegacyProduct::query()
            ->select([
                'id',
                'product_name',
                'product_photo',
                'mrp',
                'selling',
                'status',
            ])
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        return view('storefront.home', [
            'products' => $products,
        ]);
    }
}
