<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureLegacyCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = (int) $request->session()->get('legacy_customer_id', 0);
        if (!$id) {
            return response()->json(['message' => 'Please sign in to continue.', 'authenticated' => false], 401);
        }

        $valid = DB::connection('mysql')->table('user')
            ->where('id', $id)->where('typ', '3')->where('status', '1')->exists();
        if (!$valid) {
            $request->session()->forget('legacy_customer_id');
            return response()->json(['message' => 'Your session has expired. Please sign in again.', 'authenticated' => false], 401);
        }

        return $next($request);
    }
}
