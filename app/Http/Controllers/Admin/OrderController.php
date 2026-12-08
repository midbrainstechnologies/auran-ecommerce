<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\OrderMailer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    private function db() { return DB::connection('mysql'); }

    private function statusLabels(): array
    {
        return ['0' => 'Payment Pending', '1' => 'Placed', '2' => 'Accepted', '3' => 'Processing', '4' => 'Delivered'];
    }

    public function index(Request $request)
    {
        $db = $this->db();
        $query = $db->table('order_table as o')
            ->leftJoin('address as a', 'a.id', '=', 'o.address_id')
            ->leftJoin('user as u', function ($join) { $join->on('u.id', '=', 'o.user_id')->where('u.typ', '=', '3'); })
            ->select('o.id','o.order_id','o.user_id','o.amt','o.discount','o.shipping','o.gst','o.date','o.status','o.status2','o.paymode','o.pay_id','o.is_cancelled','o.refund_status','a.name as recipient','a.mobile as recipient_mobile','u.name as customer_name');

        if ($request->filled('q')) {
            $term = '%'.trim($request->q).'%';
            $query->where(function ($q) use ($term) { $q->where('o.order_id','like',$term)->orWhere('a.name','like',$term)->orWhere('a.mobile','like',$term)->orWhere('u.name','like',$term); });
        }
        if ($request->filled('status')) $query->where('o.status', $request->status);
        if ($request->status === 'cancelled') $query->where('o.is_cancelled','1');
        elseif ($request->filled('status')) $query->where(function($q){$q->whereNull('o.is_cancelled')->orWhere('o.is_cancelled','!=','1');});
        if ($request->filled('payment')) {
            if ($request->payment === 'paid') $query->where('o.status2','Success');
            elseif ($request->payment === 'pending') $query->whereIn('o.status2',['Pending','Payment Failed']);
        }
        if ($request->filled('from')) $query->whereDate('o.date','>=',$request->date('from'));
        if ($request->filled('to')) $query->whereDate('o.date','<=',$request->date('to'));

        $orders = $query->orderByDesc('o.id')->paginate(20)->withQueryString();
        $counts = [
            'all' => $db->table('order_table')->count(),
            'pending' => $db->table('order_table')->where('status','1')->where(function($q){$q->whereNull('is_cancelled')->orWhere('is_cancelled','!=','1');})->count(),
            'processing' => $db->table('order_table')->whereIn('status',['2','3'])->where(function($q){$q->whereNull('is_cancelled')->orWhere('is_cancelled','!=','1');})->count(),
            'delivered' => $db->table('order_table')->where('status','4')->where(function($q){$q->whereNull('is_cancelled')->orWhere('is_cancelled','!=','1');})->count(),
            'cancelled' => $db->table('order_table')->where('is_cancelled','1')->count(),
        ];
        return view('admin.orders.index', ['orders'=>$orders,'counts'=>$counts,'statusLabels'=>$this->statusLabels()]);
    }

    public function show(int $id)
    {
        $db=$this->db();
        $order=$db->table('order_table as o')->leftJoin('address as a','a.id','=','o.address_id')
            ->leftJoin('user as u',function($join){$join->on('u.id','=','o.user_id')->where('u.typ','=','3');})
            ->where('o.id',$id)->select('o.*','a.name as recipient','a.mobile as recipient_mobile','a.email as recipient_email','a.add1','a.add2','a.city','a.zip','a.state_id','u.name as account_name','u.email as account_email')->first();
        abort_unless($order,404);
        $items=$db->table('cart as c')->leftJoin('stock_table as st','st.id','=','c.product_id')->leftJoin('product as p','p.id','=','st.product_id')
            ->leftJoin('size as sz','sz.id','=','st.size_id')->leftJoin('color as co','co.id','=','st.color_id')
            ->where('c.order_id',(string)$id)->select('c.*','p.product_name','p.product_photo as product_image','p.temp_id','st.size_id','st.color_id','st.selling_price','sz.size as size_value','sz.name as size_name','co.name as color_name')->get();
        $history = Schema::connection('mysql')->hasTable('order_status_history')
            ? $db->table('order_status_history')->where('order_table_id',$id)->orderByDesc('id')->get() : collect();
        return view('admin.orders.show', ['order'=>$order,'items'=>$items,'history'=>$history,'statusLabels'=>$this->statusLabels()]);
    }

    public function update(Request $request, int $id)
    {
        $data=$request->validate([
            'status'=>['required','in:1,2,3,4'],
            'tracking_courier'=>['nullable','string','max:120'],
            'tracking_number'=>['nullable','string','max:120'],
            'tracking_url'=>['nullable','url','max:2048'],
            'refund_status'=>['nullable','in:not_required,pending,processing,refunded,failed'],
            'note'=>['nullable','string','max:1000'],
        ]);
        $db=$this->db();
        $changed = $db->transaction(function() use($db,$id,$data){
            $order=$db->table('order_table')->where('id',$id)->lockForUpdate()->first();
            if(!$order) abort(404);
            if((string)$order->is_cancelled==='1') throw ValidationException::withMessages(['status'=>'Cancelled orders cannot be moved to another fulfilment status.']);
            if((string)$order->status==='0' && (string)$order->status2!=='Success') throw ValidationException::withMessages(['status'=>'This order is awaiting successful payment. It cannot be processed yet.']);
            $old=(string)$order->status;
            $new=(string)$data['status'];
            $update=['status'=>$new];
            foreach(['tracking_courier','tracking_number','tracking_url','refund_status'] as $field){ if(array_key_exists($field,$data) && Schema::connection('mysql')->hasColumn('order_table',$field)) $update[$field]=$data[$field] ?? null; }
            if($new==='3' && Schema::connection('mysql')->hasColumn('order_table','shipped_at') && empty($order->shipped_at)) $update['shipped_at']=now();
            if($new==='4' && Schema::connection('mysql')->hasColumn('order_table','delivered_on')) $update['delivered_on']=now()->toDateString();
            $db->table('order_table')->where('id',$id)->update($update);
            if(Schema::connection('mysql')->hasTable('order_status_history')) $db->table('order_status_history')->insert(['order_table_id'=>$id,'old_status'=>$old,'new_status'=>$new,'note'=>$data['note'] ?? null,'admin_id'=>auth('admin')->id(),'created_at'=>now(),'updated_at'=>now()]);
            return $old !== $new;
        });
        if ($changed) {
            $event = ['2' => 'processing', '3' => 'shipped', '4' => 'delivered'][(string) $data['status']] ?? null;
            if ($event) OrderMailer::send($id, $event, $data['note'] ?? null);
        }
        return redirect()->route('admin.orders.show',$id)->with('success','Order updated successfully.');
    }

    public function cancel(Request $request, int $id)
    {
        $data=$request->validate(['reason'=>['required','string','max:500']]);
        $db=$this->db();
        $db->transaction(function()use($db,$id,$data){
            $order=$db->table('order_table')->where('id',$id)->lockForUpdate()->first();
            if(!$order) abort(404);
            if((string)$order->is_cancelled==='1') throw ValidationException::withMessages(['order'=>'This order is already cancelled.']);
            $lines=$db->table('cart')->where('order_id',(string)$id)->where('is_cancelled','0')->lockForUpdate()->get(['id','product_id','quantity']);
            $isCod=stripos((string)$order->paymode,'cod')!==false || stripos((string)$order->paymode,'cash')!==false;
            // COD stock is deducted at placement; online stock is deducted only after payment capture.
            $stockWasDeducted=$isCod || (string)$order->status2==='Success';
            if($stockWasDeducted) foreach($lines as $line){
                $qty=max(0,(int)$line->quantity); $stockId=(int)$line->product_id;
                if($qty<1 || $stockId<1) continue;
                $stock=$db->table('stock_table')->where('id',$stockId)->lockForUpdate()->first();
                if(!$stock) continue;
                $before=(int)$stock->stock_left; $after=$before+$qty;
                $db->table('stock_table')->where('id',$stockId)->update(['stock_left'=>$after]);
                if(Schema::connection('mysql')->hasTable('inventory_movements')) $db->table('inventory_movements')->insert(['stock_id'=>$stockId,'product_id'=>$stock->product_id,'movement_type'=>'order_cancel','quantity'=>$qty,'before_quantity'=>$before,'after_quantity'=>$after,'reason'=>'Stock restored for cancelled order '.($order->order_id ?: $id),'created_by'=>auth('admin')->id(),'created_at'=>now(),'updated_at'=>now()]);
            }
            $db->table('cart')->where('order_id',(string)$id)->where('is_cancelled','0')->update(['is_cancelled'=>'1','resone_cancelled'=>$data['reason']]);
            $db->table('order_table')->where('id',$id)->update(['is_cancelled'=>'1','status2'=>'Cancelled','customer_cancel_reason'=>$data['reason'],'cancelled_at'=>now(),'refund_status'=>$isCod?'not_required':((string)$order->status2==='Success'?'pending':'not_required')]);
            if(Schema::connection('mysql')->hasTable('order_status_history')) $db->table('order_status_history')->insert(['order_table_id'=>$id,'old_status'=>(string)$order->status,'new_status'=>'cancelled','note'=>$data['reason'],'admin_id'=>auth('admin')->id(),'created_at'=>now(),'updated_at'=>now()]);
        });
        OrderMailer::send($id, 'cancelled', $data['reason']);
        return redirect()->route('admin.orders.show',$id)->with('success','Order cancelled and available stock restored. Verify online refunds separately.');
    }
}
