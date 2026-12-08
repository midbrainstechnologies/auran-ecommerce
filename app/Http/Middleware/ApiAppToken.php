<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Log;

class ApiAppToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $mail = strtolower(trim((string) config('mobile_api.token_mail')));
        $token = (string) config('mobile_api.token');

        if ($mail === '' || $token === '') {
            return response()->json([
                'status' => false,
                'message' => 'API is not configured on the server.',
                'data' => (object) [],
            ], 503);
        }

        $sentMail = strtolower(trim((string) (
            $request->header('token_mail') ?: $request->header('token-mail')
        )));

        $sentToken = (string) $request->header('token');

        $mailMatches = hash_equals($mail, $sentMail);
        $tokenMatches = hash_equals($token, $sentToken);

        \Log::info('API email diagnostic', [
    'config_email_length' => strlen($mail),
    'request_email_length' => strlen($sentMail),
    'config_email_hex' => bin2hex($mail),
    'request_email_hex' => bin2hex($sentMail),
    'mail_matches' => hash_equals($mail, $sentMail),
    'token_matches' => $tokenMatches,
]);

        if (!$mailMatches || !$tokenMatches) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid API token.',
                'data' => (object) [],
            ], 401);
        }

        return $next($request);
    }
}
