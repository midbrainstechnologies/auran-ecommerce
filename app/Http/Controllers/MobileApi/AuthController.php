<?php

namespace App\Http\Controllers\MobileApi;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Passwordless auth: Register / Resend OTP e-mail a 6-digit code, Login exchanges
 * (email|mobile + otp) for a `user_token`.
 */
class AuthController extends BaseController
{
    /** POST /api/register (multipart/form-data) */
    public function register(Request $request): JsonResponse
    {
        $data = $this->input($request, [
            'type' => ['nullable', 'in:3'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190'],
            'mobile' => ['required', 'regex:/^[6-9][0-9]{9}$/'],
            'shop_name' => ['required_if:type,2', 'nullable', 'string', 'max:190'],
            'fssai' => ['required_if:type,2', 'nullable', 'string', 'max:30'],
            'aadhar' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'pancard' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'address' => ['required', 'string', 'max:1000'],
            'city' => ['required', 'string', 'max:150'],
            'pin_zip' => ['required', 'regex:/^[0-9]{6}$/'],
        ], [
            'mobile.regex' => 'Enter a valid 10 digit mobile number.',
            'pin_zip.regex' => 'Enter a valid 6 digit pin code.',
            'shop_name.required_if' => 'Shop name is required for shopkeepers.',
            'fssai.required_if' => 'FSSAI number is required for shopkeepers.',
        ]);

        $db = $this->db();
        $email = mb_strtolower(trim($data['email']));
        $type = '3';

        $byEmail = $db->table('user')->whereRaw('LOWER(email) = ?', [$email])->first();
        $byMobile = $db->table('user')
            ->where('mobile', $data['mobile'])
            ->where('typ', '3')
            ->first();

        // A verified account must login instead. A pending one (OTP never confirmed) is re-used.
        foreach ([$byEmail, $byMobile] as $existing) {
            if ($existing && (string) $existing->status === '1') {
                return $this->fail('An account already exists with this email or mobile. Please login.', 409);
            }
        }
        if ($byEmail && $byMobile && (int) $byEmail->id !== (int) $byMobile->id) {
            return $this->fail('This email and mobile belong to different accounts.', 409);
        }
        $existing = $byEmail ?: $byMobile;
        if ($existing && (string) $existing->typ !== '3') {
            return $this->fail('This email is not available for registration.', 409);
        }

        $fields = [
            'name' => trim($data['name']),
            'email' => $email,
            'mobile' => $data['mobile'],
            'shop_name' => $type === '2' ? trim((string) $data['shop_name']) : '',
            'fssai' => $type === '2' ? trim((string) $data['fssai']) : '',
            'add1' => $data['address'],
            'city' => $data['city'],
            'pin' => $data['pin_zip'],
            'typ' => $type,
        ];
        foreach (['aadhar', 'pancard'] as $doc) {
            if ($path = $this->storeUpload($request, $doc, $doc)) {
                $fields[$doc] = $path;
            }
        }

        if ($existing) {
            $userId = (int) $existing->id;
            $db->table('user')->where('id', $userId)->update($fields);
        } else {
            $userId = (int) $db->table('user')->insertGetId($fields + [
                // Login is OTP based; the legacy NOT NULL password column gets a random hash.
                'pass_word' => Hash::make(Str::random(40)),
                'add2' => '',
                'country' => 'India',
                'state' => '',
                'aadhar' => '',
                'pancard' => '',
                'photo' => '',
                'status' => '0',
            ]);
        }

        // Create / refresh the default delivery address from the registration details.
        $addr = $db->table('address')->where('user_id', (string) $userId)->where('status', '1')->orderBy('id')->first();
        $addrFields = [
            'name' => $fields['name'],
            'mobile' => $fields['mobile'],
            'email' => $email,
            'add1' => $fields['add1'],
            'add2' => '',
            'city' => $fields['city'],
            'zip' => $fields['pin'],
        ];
        if ($addr) {
            $db->table('address')->where('id', $addr->id)->update($addrFields);
        } else {
            $db->table('address')->insert($addrFields + [
                'status' => '1',
                'state_id' => '',
                'country_id' => 'India',
                'user_id' => (string) $userId,
                'tmp_no' => (string) random_int(100000, 999999),
                'is_default' => 1,
            ]);
        }

        $user = $db->table('user')->where('id', $userId)->first();
        $result = $this->sendOtp($user);
        if ($result['error']) {
            return $this->fail('Account saved, but the OTP could not be sent. Please use Resend OTP.', 503, ['user_id' => $userId]);
        }

        return $this->ok('Registration successful. A 6-digit OTP has been sent to your email.', [
            'user_id' => $userId,
            'otp_sent_to' => $this->maskEmail($email),
        ] + $result['debug'], 201);
    }

    /** POST /api/resend-otp  { email | mobile } */
    public function resendOtp(Request $request): JsonResponse
    {
        $this->input($request, [
            'email' => ['required_without:mobile', 'nullable', 'email'],
            'mobile' => ['required_without:email', 'nullable', 'regex:/^[6-9][0-9]{9}$/'],
        ]);

        $user = $this->findUser($request);
        if (!$user) {
            return $this->fail('No account found. Please register first.', 404);
        }

        $result = $this->sendOtp($user);
        if ($result['error']) {
            return $this->fail($result['error'], $result['throttled'] ? 429 : 503);
        }

        return $this->ok('A new OTP has been sent to your email.', ['otp_sent_to' => $this->maskEmail((string) $user->email)] + $result['debug']);
    }

    /** POST /api/login  { email | mobile, otp } */
    public function login(Request $request): JsonResponse
    {
        $data = $this->input($request, [
            'email' => ['required_without:mobile', 'nullable', 'email'],
            'mobile' => ['required_without:email', 'nullable', 'regex:/^[6-9][0-9]{9}$/'],
            'otp' => ['required', 'digits:6'],
            'device' => ['nullable', 'string', 'max:150'],
        ]);

        $user = $this->findUser($request);
        if (!$user) {
            return $this->fail('No account found. Please register first.', 404);
        }

        $key = 'customer_email_otp:' . $user->id;
        $attemptsKey = 'mobile_api_otp_attempts:' . $user->id;
        $stored = Cache::get($key);
        if (!$stored || (int) $stored['expires_at'] < now()->timestamp) {
            Cache::forget($key);
            return $this->fail('OTP expired. Please request a new one.', 422);
        }
        if (!hash_equals(
            mb_strtolower((string) ($stored['email'] ?? '')),
            mb_strtolower((string) $user->email)
        )) {
            Cache::forget($key);

            return $this->fail('OTP is invalid. Please request a new one.', 422);
        }
        if ((int) Cache::get($attemptsKey, 0) >= (int) config('mobile_api.otp_max_attempts')) {
            Cache::forget($key);
            return $this->fail('Too many incorrect attempts. Please request a new OTP.', 429);
        }
        if (!hash_equals((string) $stored['hash'], hash('sha256', $data['otp']))) {
            Cache::put($attemptsKey, (int) Cache::get($attemptsKey, 0) + 1, now()->addMinutes((int) config('mobile_api.otp_ttl_minutes')));
            return $this->fail('Incorrect OTP. Please try again.', 422);
        }

        Cache::forget($key);
        Cache::forget($attemptsKey);
        Cache::forget('customer_email_otp_sent:' . $user->id);

        // First successful OTP verification activates the account.
        if ((string) $user->status !== '1') {
            $this->db()->table('user')->where('id', $user->id)->update(['status' => '1']);
            $user->status = '1';
        }

        $plain = Str::random(64);
        $this->db()->table('api_tokens')->insert([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $plain),
            'device' => $data['device'] ?? null,
            'last_used_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->ok('Login successful.', ['user_token' => $plain, 'user' => $this->formatUser($user)]);
    }

    /** POST /api/logout */
    public function logout(Request $request): JsonResponse
    {
        $plain = (string) (
            $request->header('user_token')
            ?: $request->header('user-token')
            ?: $request->bearerToken()
        );

        $hash = hash('sha256', $plain);

        $deleted = $this->db()
            ->table('api_tokens')
            ->where('token_hash', $hash)
            ->delete();

        if (!$deleted) {
            return $this->fail('Your session has already expired. Please login again.', 401);
        }

        return $this->ok('Logout successful.');
    }

    /** POST /api/password-login */
    public function passwordLogin(Request $request): JsonResponse
    {
        $data = $this->input($request, [
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string'],
            'device' => ['nullable', 'string', 'max:150'],
        ]);

        $user = $this->db()->table('user')
            ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($data['email']))])
            ->where('typ', '3')
            ->first();

        if (!$user || !Hash::check($data['password'], (string) $user->pass_word)) {
            return $this->fail('Email or password is incorrect.', 422);
        }

        if ((string) $user->status !== '1') {
            $result = $this->sendOtp($user);

            if ($result['error']) {
                return $this->fail($result['error'], $result['throttled'] ? 429 : 503);
            }

            return $this->ok(
                'Your account is not verified. A verification OTP has been sent.',
                ['pending' => true, 'otp_sent_to' => $this->maskEmail((string) $user->email)] + $result['debug']
            );
        }

        return $this->issueToken($user, $data['device'] ?? null);
    }

    /** POST /api/password/forgot */
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $this->input($request, [
            'email' => ['required', 'email', 'max:190'],
        ]);

        $email = mb_strtolower(trim($data['email']));

        $user = $this->db()->table('user')
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('typ', '3')
            ->where('status', '1')
            ->first();

        // Do not reveal whether the account exists.
        if (!$user) {
            return $this->ok('If an active account exists for this email, a reset code has been sent.');
        }

        $id = (int) $user->id;
        $key = 'customer_password_reset:' . $id;
        $sentKey = 'customer_password_reset_sent:' . $id;

        if (Cache::has($sentKey)) {
            return $this->fail('Please wait before requesting another reset code.', 429);
        }

        $code = (string) random_int(100000, 999999);

        Cache::put($key, [
            'hash' => hash('sha256', $code),
            'email' => $email,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ], now()->addMinutes(10));

        Cache::put($sentKey, true, now()->addSeconds(60));

        try {
            Mail::html(
                '<div style="font-family:Arial,sans-serif">'
                    . '<h2>Password reset</h2>'
                    . '<p>Your Midbrains Ecommerce password reset code is:</p>'
                    . '<h1 style="letter-spacing:8px">' . e($code) . '</h1>'
                    . '<p>This code expires in 10 minutes. If you did not request it, ignore this email.</p>'
                    . '</div>',
                function ($message) use ($email) {
                    $message->to($email)->subject('Reset your Midbrains Ecommerce password');
                }
            );
        } catch (\Throwable $e) {
            report($e);
            Cache::forget($key);
            Cache::forget($sentKey);

            return $this->fail('Unable to send the reset code right now. Please try again later.', 503);
        }

        return $this->ok('If an active account exists for this email, a reset code has been sent.');
    }


    /** POST /api/password/reset */
    public function resetPassword(Request $request): JsonResponse
    {
        $data = $this->input($request, [
            'email' => ['required', 'email', 'max:190'],
            'otp' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $email = mb_strtolower(trim($data['email']));

        $user = $this->db()->table('user')
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('typ', '3')
            ->where('status', '1')
            ->first();

        if (!$user) {
            return $this->fail('The reset code is invalid or expired.', 422);
        }

        $id = (int) $user->id;
        $key = 'customer_password_reset:' . $id;
        $stored = Cache::get($key);

        if (
            !$stored ||
            (int) ($stored['expires_at'] ?? 0) < now()->timestamp ||
            !hash_equals((string) ($stored['email'] ?? ''), $email) ||
            !hash_equals((string) ($stored['hash'] ?? ''), hash('sha256', $data['otp']))
        ) {
            return $this->fail('The reset code is invalid or expired.', 422);
        }

        $this->db()->table('user')->where('id', $id)->update([
            'pass_word' => Hash::make($data['password']),
        ]);

        Cache::forget($key);
        Cache::forget('customer_password_reset_sent:' . $id);

        // Revoke all existing mobile tokens after password reset.
        $this->db()->table('api_tokens')->where('user_id', $id)->delete();

        return $this->ok('Password reset successfully. Please sign in with your new password.');
    }

    private function issueToken(object $user, ?string $device = null): JsonResponse
    {
        $plain = Str::random(64);

        $this->db()->table('api_tokens')->insert([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $plain),
            'device' => $device,
            'last_used_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->ok('Login successful.', [
            'user_token' => $plain,
            'user' => $this->formatUser($user),
        ]);
    }

    /** POST /api/firebase-login */
    public function firebaseLogin(Request $request): JsonResponse
    {
        $data = $this->input($request, [
            'id_token' => ['required', 'string', 'max:10000'],
            'device' => ['nullable', 'string', 'max:150'],
        ]);

        $parts = explode('.', $data['id_token']);

        if (count($parts) !== 3) {
            return $this->fail('Invalid Firebase token.', 401);
        }

        $decode = static function (string $part): array {
            $raw = base64_decode(strtr($part, '-_', '+/'), true);
            $json = $raw === false ? null : json_decode($raw, true);

            return is_array($json) ? $json : [];
        };

        $header = $decode($parts[0]);
        $claims = $decode($parts[1]);

        if (($header['alg'] ?? '') !== 'RS256' || empty($header['kid'])) {
            return $this->fail('Unsupported Firebase token.', 401);
        }

        try {
            $keysResponse = \Illuminate\Support\Facades\Http::timeout(8)
                ->get('https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com');

            $cert = $keysResponse->json($header['kid']);

            if (!$keysResponse->successful() || !$cert) {
                throw new \RuntimeException('Firebase signing key unavailable');
            }

            $signature = base64_decode(strtr($parts[2], '-_', '+/'), true);

            $valid = $signature !== false &&
                openssl_verify(
                    $parts[0] . '.' . $parts[1],
                    $signature,
                    $cert,
                    OPENSSL_ALGO_SHA256
                ) === 1;
        } catch (\Throwable $e) {
            report($e);

            return $this->fail('Could not verify Google sign-in. Please try again.', 503);
        }

        $projectId = config('services.firebase.project_id');
        $now = time();

        $validClaims = $valid
            && $projectId
            && ($claims['aud'] ?? null) === $projectId
            && ($claims['iss'] ?? null) === 'https://securetoken.google.com/' . $projectId
            && !empty($claims['sub'])
            && (int) ($claims['exp'] ?? 0) > $now
            && (int) ($claims['iat'] ?? 0) <= $now + 60
            && !empty($claims['email'])
            && (($claims['email_verified'] ?? false) === true || ($claims['email_verified'] ?? '') === 'true');

        if (!$validClaims) {
            return $this->fail('Invalid Firebase sign-in token.', 401);
        }

        if (($claims['firebase']['sign_in_provider'] ?? '') !== 'google.com') {
            return $this->fail('Only Google sign-in is accepted through Firebase.', 403);
        }

        $email = mb_strtolower(trim((string) $claims['email']));
        $firebaseUid = (string) $claims['sub'];
        $db = $this->db();

        $link = $db->table('firebase_customer_links')
            ->where('firebase_uid', $firebaseUid)
            ->first();

        $user = $link
            ? $db->table('user')->where('id', $link->user_id)->where('typ', '3')->first()
            : null;

        if ($link && !$user) {
            return $this->fail('This Google identity is linked to an unavailable customer record. Please contact support.', 409);
        }

        if (!$user) {
            $user = $db->table('user')
                ->whereRaw('LOWER(email) = ?', [$email])
                ->where('typ', '3')
                ->first();
        }

        if (!$user) {
            $name = trim((string) ($claims['name'] ?? '')) ?: Str::before($email, '@');

            $userId = $db->table('user')->insertGetId([
                'name' => mb_substr($name, 0, 150),
                'email' => $email,
                'mobile' => (string) ($claims['phone_number'] ?? ''),
                'pass_word' => Hash::make(Str::random(64)),
                'shop_name' => '',
                'add1' => '',
                'add2' => '',
                'country' => 'India',
                'state' => '',
                'city' => '',
                'pin' => '',
                'fssai' => '',
                'aadhar' => '',
                'pancard' => '',
                'photo' => '',
                'typ' => '3',
                'status' => '0',
            ]);

            $user = $db->table('user')->where('id', $userId)->first();
        } else {
            $userId = (int) $user->id;
        }

        if ($link && (int) $link->user_id !== $userId) {
            return $this->fail('This Google identity is already linked to another customer account.', 409);
        }

        $db->table('firebase_customer_links')->updateOrInsert(
            ['firebase_uid' => $firebaseUid],
            [
                'user_id' => $userId,
                'email' => $email,
                'provider' => 'google.com',
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        if ((string) $user->status !== '1') {
            $result = $this->sendOtp($user);

            if ($result['error']) {
                return $this->ok(
                    'Your registration is saved, but the verification email could not be sent. Please request a new code.',
                    ['pending' => true, 'email_otp_sent' => false]
                );
            }

            return $this->ok(
                'Your registration is saved. A verification code has been sent to your email.',
                [
                    'pending' => true,
                    'email_otp_sent' => true,
                    'otp_sent_to' => $this->maskEmail($email),
                ] + $result['debug']
            );
        }

        return $this->issueToken($user, $data['device'] ?? null);
    }

    private function findUser(Request $request): ?object
    {
        $query = $this->db()->table('user')->where('typ', '3');

        if ($request->filled('email')) {
            $query->whereRaw('LOWER(email) = ?', [
                mb_strtolower(trim((string) $request->input('email')))
            ]);
        } else {
            $query->where('mobile', (string) $request->input('mobile'));
        }

        return $query->first();
    }
    /** @return array{error: ?string, throttled: bool, debug: array} */
    private function sendOtp(object $user): array
    {
        $sentKey = 'customer_email_otp_sent:' . $user->id;

        if (Cache::has($sentKey)) {
            return [
                'error' => 'Please wait before requesting another OTP.',
                'throttled' => true,
                'debug' => [],
            ];
        }

        $code = (string) random_int(100000, 999999);
        $ttl = (int) config('mobile_api.otp_ttl_minutes');

        Cache::put('customer_email_otp:' . $user->id, [
            'hash' => hash('sha256', $code),
            'email' => mb_strtolower(trim((string) $user->email)),
            'expires_at' => now()->addMinutes($ttl)->timestamp,
        ], now()->addMinutes($ttl));

        Cache::forget('mobile_api_otp_attempts:' . $user->id);

        Cache::put(
            $sentKey,
            true,
            now()->addSeconds((int) config('mobile_api.otp_resend_seconds'))
        );

        $debug = (config('mobile_api.expose_otp') && config('app.debug'))
            ? ['otp' => $code]
            : [];

        try {
            $name = e($user->name ?: 'Customer');

            Mail::html(
                '<div style="font-family:Arial,sans-serif;max-width:520px;margin:auto;padding:24px;color:#222">'
                    . '<h2>Your verification code</h2>'
                    . '<p>Hello ' . $name . ',</p>'
                    . '<p>Use this OTP to continue:</p>'
                    . '<div style="font-size:32px;font-weight:700;letter-spacing:8px;padding:16px;background:#f4f4f4;text-align:center">'
                    . $code
                    . '</div>'
                    . '<p>It is valid for ' . $ttl . ' minutes. If you did not request it, ignore this email.</p>'
                    . '</div>',
                function ($message) use ($user) {
                    $message->to((string) $user->email, (string) $user->name)
                        ->subject('Your Midbrains  verification code');
                }
            );
        } catch (\Throwable $e) {
            report($e);

            if (!$debug) {
                Cache::forget($sentKey);

                return [
                    'error' => 'We could not send the OTP email. Please try again shortly.',
                    'throttled' => false,
                    'debug' => [],
                ];
            }
        }

        return [
            'error' => null,
            'throttled' => false,
            'debug' => $debug,
        ];
    }

    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 2) . str_repeat('*', max(2, mb_strlen($local) - 2)) . '@' . $domain;
    }
}
