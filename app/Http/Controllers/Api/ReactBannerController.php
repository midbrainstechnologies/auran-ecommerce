<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
class ReactBannerController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $type = $request->query('type', 'home');
        abort_unless(in_array($type, ['home','category','subcategory'], true), 422);
        $db = DB::connection('mysql');
        $query = $db->table('homepage_banners')->where('is_active', true)->where('page_type', $type);
        if ($type === 'category') $query->where('category_id', (int) $request->query('category_id'));
        if ($type === 'subcategory') $query->where('subcategory_id', (int) $request->query('subcategory_id'));
        $banners = $query->orderBy('sort_order')->orderBy('id')->get();
        $fallback = false;
        if ($type === 'subcategory' && $banners->isEmpty() && $request->filled('category_id')) {
            $banners = $db->table('homepage_banners')->where('is_active', true)->where('page_type','category')
                ->where('category_id',(int)$request->query('category_id'))->orderBy('sort_order')->orderBy('id')->get();
            $fallback = $banners->isNotEmpty();
        }
        return response()->json(['banners'=>$banners->map(fn($b)=>['id'=>(int)$b->id,'image'=>asset(ltrim($b->image_path,'/')),'autoplay'=>(bool)$b->autoplay,'interval_ms'=>(int)$b->interval_ms])->values(),'fallback'=>$fallback]);
    }
}
