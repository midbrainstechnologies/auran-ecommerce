<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
{
    private function db() { return DB::connection('mysql'); }

    public function index(Request $request)
    {
        $db=$this->db();
        $query=$db->table('stock_table as st')
            ->join('product as p','p.id','=','st.product_id')
            ->leftJoin('color as c','c.id','=','st.color_id')
            ->leftJoin('size as s','s.id','=','st.size_id')
            ->select('st.*','p.product_name','p.temp_id','p.product_photo','c.name as color_name','s.name as size_name','s.size as size_value');
        if($request->filled('q')) $query->where(function($q) use($request){$term='%'.$request->q.'%';$q->where('p.product_name','like',$term)->orWhere('p.temp_id','like',$term)->orWhere('st.id',$request->q);});
        if($request->stock==='low') $query->where('st.status','1')->where('st.stock_left','>',0)->where('st.stock_left','<=',5);
        if($request->stock==='out') $query->where('st.stock_left','<=',0);
        if($request->stock==='available') $query->where('st.stock_left','>',0);
        $rows=$query->orderBy('p.product_name')->orderBy('st.id')->paginate(20)->withQueryString();
        $stats=[
            'products'=>$db->table('product')->where('status','1')->count(),
            'variants'=>$db->table('stock_table')->where('status','1')->count(),
            'low'=>$db->table('stock_table')->where('status','1')->whereBetween('stock_left',[1,5])->count(),
            'out'=>$db->table('stock_table')->where('status','1')->where('stock_left','<=',0)->count(),
        ];
        return view('admin.inventory.index',compact('rows','stats'));
    }

    public function adjust(Request $request)
    {
        $data=$request->validate([
            'stock_id'=>['required','integer','exists:stock_table,id'],
            'adjustment_type'=>['required','in:add,remove,set'],
            'quantity'=>['required','integer','min:0'],
            'reason'=>['required','string','max:500'],
        ]);
        $db=$this->db();
        $db->transaction(function() use($db,$data) {
            $variant=$db->table('stock_table')->where('id',$data['stock_id'])->lockForUpdate()->first();
            if(!$variant) throw ValidationException::withMessages(['stock_id'=>'Stock variant not found.']);
            $before=(int)$variant->stock_left;
            $qty=(int)$data['quantity'];
            $after=match($data['adjustment_type']) {
                'add'=>$before+$qty,
                'remove'=>$before-$qty,
                default=>$qty,
            };
            if($after<0) throw ValidationException::withMessages(['quantity'=>'Available stock cannot become negative.']);
            $stockUpdate = ['stock_left'=>$after];
            if ($data['adjustment_type']==='add') {
                $stockUpdate['stock'] = (int)$variant->stock + $qty;
            }
            $db->table('stock_table')->where('id',$variant->id)->update($stockUpdate);
            $db->table('inventory_movements')->insert([
                'stock_id'=>$variant->id,'product_id'=>$variant->product_id,
                'movement_type'=>$data['adjustment_type'],'quantity'=>$qty,
                'before_quantity'=>$before,'after_quantity'=>$after,
                'reason'=>$data['reason'],'created_by'=>auth('admin')->id(),
                'created_at'=>now(),'updated_at'=>now(),
            ]);
        });
        return back()->with('success','Stock adjusted successfully.');
    }

    public function history(Request $request)
    {
        $query=$this->db()->table('inventory_movements as m')
            ->join('product as p','p.id','=','m.product_id')
            ->join('stock_table as st','st.id','=','m.stock_id')
            ->select('m.*','p.product_name','p.temp_id','st.color_id','st.size_id')
            ->orderByDesc('m.id');
        if($request->filled('q')) $query->where(function($q)use($request){$t='%'.$request->q.'%';$q->where('p.product_name','like',$t)->orWhere('p.temp_id','like',$t);});
        $rows=$query->paginate(25)->withQueryString();
        return view('admin.inventory.history',compact('rows'));
    }
}
