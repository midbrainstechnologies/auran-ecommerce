<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends Controller
{
    private function db() { return DB::connection('mysql'); }

    public function index(Request $request)
    {
        $db = $this->db();
        $query = $db->table('user as u')->where('u.typ', '3')
            ->select('u.id','u.name','u.email','u.mobile','u.status','u.created_at');

        if ($request->filled('q')) {
            $term = '%' . trim($request->q) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('u.name','like',$term)->orWhere('u.email','like',$term)
                  ->orWhere('u.mobile','like',$term)->orWhere('u.id','like',$term);
            });
        }
        if ($request->status === 'active') $query->where('u.status','1');
        elseif ($request->status === 'pending') $query->where('u.status','0');

        $customers = $query->orderByDesc('u.id')->paginate(20)->withQueryString();
        $ids = $customers->getCollection()->pluck('id')->all();
        $orderCounts = $ids ? $db->table('order_table')->select('user_id', DB::raw('COUNT(*) as total'))
            ->whereIn('user_id',$ids)->groupBy('user_id')->pluck('total','user_id') : collect();

        $counts = [
            'all' => $db->table('user')->where('typ','3')->count(),
            'active' => $db->table('user')->where('typ','3')->where('status','1')->count(),
            'pending' => $db->table('user')->where('typ','3')->where('status','0')->count(),
            'recent' => $db->table('user')->where('typ','3')->where('created_at','>=',now()->subDays(30))->count(),
        ];

        return view('admin.customers.index', compact('customers','counts','orderCounts'));
    }

    public function show(int $id)
    {
        $db = $this->db();
        $customer = $db->table('user')->where('id',$id)->where('typ','3')->first();
        abort_unless($customer,404);

        $orders = $db->table('order_table as o')
            ->leftJoin('address as a','a.id','=','o.address_id')
            ->where('o.user_id',(string)$id)
            ->select('o.id','o.order_id','o.amt','o.discount','o.shipping','o.gst','o.date','o.status','o.status2','o.is_cancelled','a.name as recipient')
            ->orderByDesc('o.id')->paginate(10);

        $addresses = $db->table('address')->where('user_id',(string)$id)->orderByDesc('id')->get();
        $summary = [
            'orders' => $db->table('order_table')->where('user_id',(string)$id)->count(),
            'delivered' => $db->table('order_table')->where('user_id',(string)$id)->where('status','4')->where(function($q){$q->whereNull('is_cancelled')->orWhere('is_cancelled','!=','1');})->count(),
            'cancelled' => $db->table('order_table')->where('user_id',(string)$id)->where('is_cancelled','1')->count(),
            'spent' => (float)$db->table('order_table')->where('user_id',(string)$id)->where('status2','Success')->where(function($q){$q->whereNull('is_cancelled')->orWhere('is_cancelled','!=','1');})->sum('amt'),
        ];
        return view('admin.customers.show',compact('customer','orders','addresses','summary'));
    }

    public function export(): StreamedResponse
    {
        $customers = $this->db()->table('user')->where('typ','3')->orderBy('id')->get(['id','name','email','mobile','status','created_at']);
        return response()->streamDownload(function () use ($customers) {
            $out = fopen('php://output','w');
            fputcsv($out,['Customer ID','Name','Email','Mobile','Email Verification','Registered At']);
            foreach ($customers as $c) fputcsv($out,[$c->id,$c->name,$c->email,$c->mobile,(string)$c->status==='1'?'Verified':'Pending',$c->created_at]);
            fclose($out);
        }, 'ecommerce-customers-' . now()->format('Y-m-d') . '.csv', ['Content-Type'=>'text/csv; charset=UTF-8']);
    }
}
