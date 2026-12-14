<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves a customer session when one is supplied, but permits guests to
 * access public catalogue endpoints. Invalid supplied sessions are rejected.
 */
class ApiOptionalUserAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = (string) (
            $request->header('user_token')
            ?: $request->header('user-token')
            ?: $request->bearerToken()
        );

        if ($plain === '') {
            return $next($request);
        }

        $db = DB::connection('mysql');
        $hash = hash('sha256', $plain);
        $row = $db->table('api_tokens')->where('token_hash', $hash)->first();

        if (!$row) {
            return $this->unauthorized('Your session has expired. Please login again.');
        }

        $user = $db->table('user')
            ->where('id', $row->user_id)
            ->whereIn('typ', ['2', '3'])
            ->where('status', '1')
            ->first();

        if (!$user) {
            return $this->unauthorized('Your account is not active.');
        }

        if (!$row->last_used_at || now()->diffInMinutes($row->last_used_at, true) >= 5) {
            $db->table('api_tokens')->where('id', $row->id)->update(['last_used_at' => now()]);
        }

        $request->attributes->set('api_user', $user);

        return $next($request);
    }

    private function unauthorized(string $message): Response
    {
        return response()->json([
            'status' => false,
            'message' => $message,
            'data' => (object) [],
        ], 401);
    }
}
