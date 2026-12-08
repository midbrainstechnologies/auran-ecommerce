<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
class HomepageBannerController extends Controller
{
    public function index() {
        $db=DB::connection('mysql');
        $banners=$db->table('homepage_banners as b')->leftJoin('category as c','c.id','=','b.category_id')->leftJoin('sub_category as s','s.id','=','b.subcategory_id')
            ->select('b.*','c.name as category_name','s.name as subcategory_name')->orderBy('b.page_type')->orderBy('b.category_id')->orderBy('b.subcategory_id')->orderBy('b.sort_order')->orderByDesc('b.id')->get();
        $categories=$db->table('category')->orderBy('name')->get(['id','name']);
        $subcategories=$db->table('sub_category')->orderBy('name')->get(['id','cat_id','name']);
        return view('admin.banners.index',compact('banners','categories','subcategories'));
    }
    public function store(Request $request) {
        $data=$this->validated($request,true); $data['image_path']=$this->saveImage($request); $data['created_at']=now(); $data['updated_at']=now();
        DB::connection('mysql')->table('homepage_banners')->insert($data);
        return back()->with('success','Banner added to slider.');
    }
    public function update(Request $request,int $id) {
        $db=DB::connection('mysql'); $banner=$db->table('homepage_banners')->where('id',$id)->first(); abort_unless($banner,404);
        $data=$this->validated($request,false);
        if($request->hasFile('image')) { $new=$this->saveImage($request); $this->deleteImage($banner->image_path); $data['image_path']=$new; }
        $data['updated_at']=now(); $db->table('homepage_banners')->where('id',$id)->update($data);
        return back()->with('success','Banner updated.');
    }
    public function activate(int $id) {
        $db=DB::connection('mysql'); abort_unless($db->table('homepage_banners')->where('id',$id)->exists(),404);
        $db->table('homepage_banners')->where('id',$id)->update(['is_active'=>true,'updated_at'=>now()]);
        return back()->with('success','Banner activated.');
    }
    public function destroy(int $id) {
        $db=DB::connection('mysql'); $banner=$db->table('homepage_banners')->where('id',$id)->first(); abort_unless($banner,404);
        $db->table('homepage_banners')->where('id',$id)->delete(); $this->deleteImage($banner->image_path); return back()->with('success','Banner deleted.');
    }
    private function validated(Request $request,bool $required): array {
        $data=$request->validate([
            'page_type'=>['required','in:home,category,subcategory'], 'category_id'=>['nullable','integer','exists:mysql.category,id'],
            'subcategory_id'=>['nullable','integer','exists:mysql.sub_category,id'], 'sort_order'=>['nullable','integer','min:0','max:9999'],
            'is_active'=>['nullable','boolean'],'autoplay'=>['nullable','boolean'],'interval_ms'=>['nullable','integer','min:2000','max:15000'],
            'image'=>[$required?'required':'nullable','image','mimes:jpg,jpeg,png,webp','max:10240']
        ]);
        if($data['page_type']==='home'){ $data['category_id']=null; $data['subcategory_id']=null; }
        elseif($data['page_type']==='category'){ if(empty($data['category_id'])) abort(422,'Please select a category.'); $data['subcategory_id']=null; }
        else { if(empty($data['subcategory_id'])) abort(422,'Please select a subcategory.'); $sub=DB::connection('mysql')->table('sub_category')->where('id',$data['subcategory_id'])->first(); abort_unless($sub,422); $data['category_id']=(int)$sub->cat_id; }
        $data['title']=null; $data['subtitle']=null; $data['starting_price']=null; $data['button_text']=''; $data['button_url']='';
        $data['is_active']=$request->boolean('is_active'); $data['autoplay']=$request->boolean('autoplay',true); $data['interval_ms']=(int)($data['interval_ms']??5000); $data['sort_order']=(int)($data['sort_order']??0); unset($data['image']); return $data;
    }
    private function saveImage(Request $request): string { $dir=public_path('banners'); File::ensureDirectoryExists($dir); $file=$request->file('image'); $name=Str::uuid().'.'.strtolower($file->getClientOriginalExtension()); $file->move($dir,$name); return 'banners/'.$name; }
    private function deleteImage(?string $path): void { if(!$path||!str_starts_with($path,'banners/'))return; $full=public_path($path); if(File::exists($full))File::delete($full); }
}
