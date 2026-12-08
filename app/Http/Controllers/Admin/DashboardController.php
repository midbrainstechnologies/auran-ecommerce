<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $db = DB::connection('mysql');


        $orders = $db->table('order_table');
        $products = $db->table('product');
        $customers = $db->table('user')->where('typ', '3');
        $stock = $db->table('stock_table');

        $validOrders = (clone $orders)->whereIn('status', ['1', '2', '3', '4'])
            ->where(function ($query) {
                $query->whereNull('is_cancelled')->orWhere('is_cancelled', '!=', '1');
            });

        $stats = [
            'orders' => (clone $validOrders)->count(),
            'pending_orders' => (clone $validOrders)->where('status', '1')->count(),
            'revenue' => (float) (clone $validOrders)->sum(DB::raw('CAST(amt AS DECIMAL(14,2))')),
            'customers' => (clone $customers)->where('status', '1')->count(),
            'products' => (clone $products)->where('status', '1')->count(),
            'low_stock' => (clone $stock)->where('status', '1')->where('stock_left', '<=', 5)->count(),
        ];

        $recentOrders = $db->table('order_table as o')
            ->leftJoin('user as u', function ($join) {
                $join->on('u.id', '=', 'o.user_id')->where('u.typ', '=', '3');
            })
            ->select([
                'o.id', 'o.order_id', 'o.user_id', 'o.amt', 'o.status',
                'o.status2', 'o.paymode', 'o.date', 'o.is_cancelled',
                'u.name as customer_name',
            ])
            ->orderByDesc('o.id')
            ->limit(8)
            ->get();

        $statusLabels = [
            '0' => 'Not placed',
            '1' => 'Placed',
            '2' => 'Accepted',
            '3' => 'Processing',
            '4' => 'Completed',
        ];

        return view('admin.dashboard', compact('stats', 'recentOrders', 'statusLabels'));
    }
}
