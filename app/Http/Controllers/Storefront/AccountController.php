<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{

    /**
     * Attach guest orders to a customer only after the customer's mobile has
     * been verified by the storefront OTP flow. Only unassigned guest orders
     * (user_id = 0) with a matching order-address mobile are eligible.
     */
    private function claimGuestOrdersForVerifiedMobile(int $customerId, string $verifiedMobile): int
    {
        $normalizeMobile = static fn($value): string => preg_replace('/\D+/', '', (string) $value);
        $verifiedMobile = $normalizeMobile($verifiedMobile);

        if ($customerId <= 0 || $verifiedMobile === '') {
            return 0;
        }

        $db = DB::connection();
        return $db->transaction(function () use ($db, $customerId, $verifiedMobile, $normalizeMobile) {
            $guestOrders = $db->table('order_table as o')
                ->join('address as a', 'a.id', '=', 'o.address_id')
                ->where('o.user_id', '0')
                ->where('a.user_id', '0')
                ->select(['o.id', 'o.address_id', 'a.mobile'])
                ->orderBy('o.id')
                ->get();

            $matched = $guestOrders->filter(
                fn($order) => $normalizeMobile($order->mobile) === $verifiedMobile
            );

            if ($matched->isEmpty()) {
                return 0;
            }

            $orderIds = $matched->pluck('id')->map(fn($id) => (string) $id)->all();
            $addressIds = $matched->pluck('address_id')->unique()->map(fn($id) => (int) $id)->all();

            $updatedOrders = $db->table('order_table')
                ->whereIn('id', $orderIds)
                ->where('user_id', '0')
                ->update(['user_id' => (string) $customerId]);

            if ($updatedOrders > 0) {
                $db->table('cart')
                    ->whereIn('order_id', $orderIds)
                    ->where('user_id', '0')
                    ->update(['user_id' => (string) $customerId]);

                $db->table('address')
                    ->whereIn('id', $addressIds)
                    ->where('user_id', '0')
                    ->update(['user_id' => (string) $customerId]);
            }

            return $updatedOrders;
        });
    }

    private function customerId(Request $request): ?int
    {
        $id = $request->session()->get('legacy_customer_id');
        return $id ? (int) $id : null;
    }

    /** Manual email/password registration. Firebase is deliberately not used here. */
    public function emailRegister(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190'],
            'mobile' => ['required', 'regex:/^[6-9][0-9]{9}$/'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
        $email = mb_strtolower(trim($data['email']));
        $db = DB::connection();
        $mobileOwner = $db->table('user')->where('mobile', $data['mobile'])->where('typ', '3')->first();
        if ($mobileOwner && (!$db->table('user')->where('id', $mobileOwner->id)->whereRaw('LOWER(email) = ?', [$email])->exists())) {
            return response()->json(['message' => 'This mobile number is already associated with another account. Please sign in to that account.'], 409);
        }
        $existing = $db->table('user')->whereRaw('LOWER(email) = ?', [$email])->where('typ', '3')->first();
        if ($existing) {
            if ((string) $existing->status === '1') {
                return response()->json(['message' => 'An account already exists. Please sign in.'], 409);
            }
            $customerId = (int) $existing->id;
            $db->table('user')->where('id', $customerId)->update([
                'name' => $data['name'],
                'mobile' => $data['mobile'],
                'pass_word' => Hash::make($data['password']),
            ]);
        } else {
            $customerId = $db->table('user')->insertGetId([
                'name' => $data['name'],
                'email' => $email,
                'mobile' => $data['mobile'],
                'pass_word' => Hash::make($data['password']),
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
        }

        $request->session()->put('pending_email_customer_id', $customerId);
        try {
            $customer = $db->table('user')->where('id', $customerId)->first();
            $this->deliverEmailOtp($customerId, $email, (string) $customer->name);
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['message' => 'Account saved as pending, but the email could not be sent. Check Gmail SMTP settings and try resending.'], 503);
        }
        return response()->json(['message' => 'Account saved. Enter the verification code sent to your email.', 'pending' => true]);
    }

    /** Manual email/password login. Firebase is deliberately not used here. */
    public function emailLogin(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string'],
        ]);
        $customer = DB::connection()->table('user')
            ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($data['email']))])
            ->where('typ', '3')->first();

        if (!$customer || !Hash::check($data['password'], (string) $customer->pass_word)) {
            return response()->json(['message' => 'Email or password is incorrect.'], 422);
        }
        if ((string) $customer->status !== '1') {
            $request->session()->put('pending_email_customer_id', (int) $customer->id);
            try {
                $this->deliverEmailOtp((int) $customer->id, (string) $customer->email, (string) $customer->name);
            } catch (\Throwable $e) {
                report($e);
                return response()->json(['message' => 'Your account is still pending. We could not send the verification code; please try again shortly.'], 503);
            }
            return response()->json(['message' => 'Your email is not verified. We sent you a verification code.', 'pending' => true]);
        }

        $request->session()->regenerate();
        $request->session()->put('legacy_customer_id', (int) $customer->id);
        return response()->json(['message' => 'Signed in successfully.', 'authenticated' => true]);
    }

    /** Verify a Firebase ID token and attach it to the legacy customer session. */
    public function firebaseLogin(Request $request): JsonResponse
    {
        $data = $request->validate(['id_token' => ['required', 'string', 'max:10000']]);
        $parts = explode('.', $data['id_token']);
        if (count($parts) !== 3) return response()->json(['message' => 'Invalid Firebase token.'], 401);

        $decode = static function (string $part): array {
            $raw = base64_decode(strtr($part, '-_', '+/'), true);
            $json = $raw === false ? null : json_decode($raw, true);
            return is_array($json) ? $json : [];
        };
        $header = $decode($parts[0]);
        $claims = $decode($parts[1]);
        if (($header['alg'] ?? '') !== 'RS256' || empty($header['kid'])) {
            return response()->json(['message' => 'Unsupported Firebase token.'], 401);
        }

        try {
            $keysResponse = Http::timeout(8)->get('https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com');
            $cert = $keysResponse->json($header['kid']);
            if (!$keysResponse->successful() || !$cert) throw new \RuntimeException('Firebase signing key unavailable');
            $signature = base64_decode(strtr($parts[2], '-_', '+/'), true);
            $valid = $signature !== false && openssl_verify($parts[0] . '.' . $parts[1], $signature, $cert, OPENSSL_ALGO_SHA256) === 1;
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['message' => 'Could not verify Firebase sign-in. Please try again.'], 503);
        }

        $projectId = config('services.firebase.project_id');
        $now = time();
        $validClaims = $valid
            && ($claims['aud'] ?? null) === $projectId
            && ($claims['iss'] ?? null) === 'https://securetoken.google.com/' . $projectId
            && !empty($claims['sub'])
            && (int) ($claims['exp'] ?? 0) > $now
            && (int) ($claims['iat'] ?? 0) <= $now + 60
            && !empty($claims['email'])
            && (($claims['email_verified'] ?? false) === true || ($claims['email_verified'] ?? '') === 'true');
        if (!$validClaims) return response()->json(['message' => 'Invalid Firebase sign-in token.'], 401);
        // Firebase is reserved exclusively for Google provider sign-in.
        if (($claims['firebase']['sign_in_provider'] ?? '') !== 'google.com') {
            return response()->json(['message' => 'Only Google sign-in is accepted through Firebase.'], 403);
        }

        $email = mb_strtolower(trim($claims['email']));
        $firebaseUid = (string) $claims['sub'];
        $db = DB::connection();

        // Resolve an already-linked Firebase identity first, then safely link by verified email.
        $link = $db->table('firebase_customer_links')->where('firebase_uid', $firebaseUid)->first();
        $customer = $link
            ? $db->table('user')->where('id', $link->user_id)->where('typ', '3')->first()
            : null;

        if ($link && !$customer) {
            return response()->json(['message' => 'This Google identity is linked to an unavailable customer record. Please contact support.'], 409);
        }

        if (!$customer) {
            $customer = $db->table('user')->whereRaw('LOWER(email) = ?', [$email])
                ->where('typ', '3')->first();
        }

        if (!$customer) {
            $name = trim((string) ($claims['name'] ?? '')) ?: Str::before($email, '@');
            $customerId = $db->table('user')->insertGetId([
                'name' => mb_substr($name, 0, 150),
                'email' => $email,
                'mobile' => (string) ($claims['phone_number'] ?? ''),
                'pass_word' => bin2hex(random_bytes(32)),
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
        } else {
            $customerId = (int) $customer->id;
            $updates = [];
            if (empty($customer->email)) $updates['email'] = $email;
            if (empty($customer->name) && !empty($claims['name'])) $updates['name'] = mb_substr(trim($claims['name']), 0, 150);
            if (empty($customer->mobile) && !empty($claims['phone_number'])) $updates['mobile'] = $claims['phone_number'];
            if ($updates) $db->table('user')->where('id', $customerId)->update($updates);
        }

        // Persist Firebase UID -> legacy MySQL customer mapping for future sign-ins.
        if ($link && (int) $link->user_id !== $customerId) {
            return response()->json(['message' => 'This Google identity is already linked to another customer account.'], 409);
        }
        $db->table('firebase_customer_links')->updateOrInsert(
            ['firebase_uid' => $firebaseUid],
            ['user_id' => $customerId, 'email' => $email, 'provider' => (string) ($claims['firebase']['sign_in_provider'] ?? 'firebase'), 'updated_at' => now(), 'created_at' => now()]
        );

        // New Firebase registrations are stored immediately as pending. Only already-approved
        // customers receive a storefront session; email verification is not required to save the row.
        $db->table('user')
            ->where('id', $customerId)
            ->update(['status' => '1']);

        $request->session()->regenerate();
        $request->session()->put('legacy_customer_id', (int) $customerId);

        return response()->json([
            'message' => 'Signed in successfully.',
            'authenticated' => true,
            'pending' => false,
        ]);

        $request->session()->regenerate();
        $request->session()->put('legacy_customer_id', (int) $customerId);
        return response()->json(['message' => 'Signed in successfully.', 'authenticated' => true, 'pending' => false]);
    }

    /** Send a short-lived email verification code using PHPMailer SMTP. */
    private function deliverEmailOtp(int $customerId, string $email, string $name): void
    {
        $email = mb_strtolower(trim($email));
        if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('A valid email address is required for verification.');
        }

        $throttleKey = 'customer_email_otp_sent:' . $customerId;
        if (Cache::has($throttleKey)) {
            throw new \RuntimeException('Please wait before requesting another verification code.');
        }

        $code = (string) random_int(100000, 999999);
        Cache::put('customer_email_otp:' . $customerId, [
            'hash' => hash('sha256', $code),
            'email' => $email,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ], now()->addMinutes(10));
        Cache::put($throttleKey, true, now()->addSeconds(60));

        $safeName = e($name ?: 'Customer');
        $safeCode = e($code);

        Mail::html(
            '<div style="font-family:Arial,sans-serif;max-width:520px;margin:auto;padding:24px;color:#222">'
                . '<h2>Verify your email</h2>'
                . '<p>Hello ' . $safeName . ',</p>'
                . '<p>Use this code to verify your Midbrains E-commerce account:</p>'
                . '<div style="font-size:32px;font-weight:700;letter-spacing:8px;padding:16px;background:#f4f4f4;text-align:center">'
                . $safeCode
                . '</div>'
                . '<p>This code expires in 10 minutes. If you did not create an account, you can ignore this email.</p>'
                . '</div>',
            function ($message) use ($email, $name) {
                $message->to($email, $name ?: 'Customer')
                    ->subject('Your Midbrains Ecommerce verification code');
            }
        );
    }

    public function resendEmailOtp(Request $request): JsonResponse
    {
        $customerId = (int) $request->session()->get('pending_email_customer_id');
        if (!$customerId) return response()->json(['message' => 'Please register or sign in again.'], 401);
        $customer = DB::connection()->table('user')->where('id', $customerId)->where('typ', '3')->first();
        if (!$customer) {
            return response()->json(['message' => 'Customer account not found.'], 404);
        }
        try {
            $this->deliverEmailOtp($customerId, (string) $customer->email, (string) $customer->name);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 429);
        }
        return response()->json(['message' => 'A new verification code has been sent.']);
    }

    public function verifyEmailOtp(Request $request): JsonResponse
    {
        $data = $request->validate(['otp' => ['required', 'digits:6']]);
        $customerId = (int) $request->session()->get('pending_email_customer_id');
        if (!$customerId) return response()->json(['message' => 'Verification session expired. Please sign in again.'], 401);
        $key = 'customer_email_otp:' . $customerId;
        $stored = Cache::get($key);
        if (!$stored || (int) ($stored['expires_at'] ?? 0) < now()->timestamp) {
            Cache::forget($key);
            return response()->json(['message' => 'Verification code expired. Please request a new one.'], 422);
        }
        if (!hash_equals((string) $stored['hash'], hash('sha256', (string) $data['otp']))) {
            return response()->json(['message' => 'Incorrect verification code. Please try again.'], 422);
        }
        $db = DB::connection();
        $customer = $db->table('user')->where('id', $customerId)->where('typ', '3')->first();
        if (!$customer) return response()->json(['message' => 'Customer record was not found.'], 404);
        if (mb_strtolower((string) $customer->email) !== mb_strtolower((string) $stored['email'])) {
            return response()->json(['message' => 'Email address changed. Please sign in again.'], 409);
        }
        $db->table('user')->where('id', $customerId)->update(['status' => '1']);
        Cache::forget($key);
        Cache::forget('customer_email_otp_sent:' . $customerId);
        $request->session()->forget('pending_email_customer_id');
        $request->session()->regenerate();
        $request->session()->put('legacy_customer_id', $customerId);
        return response()->json(['message' => 'Email verified successfully. Your account is now active.', 'authenticated' => true]);
    }

    /** Send a short-lived password-reset OTP to the registered customer email. */
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);
        $email = mb_strtolower(trim($data['email']));
        $customer = DB::connection()->table('user')->whereRaw('LOWER(email) = ?', [$email])
            ->where('typ', '3')->where('status', '1')->first();

        // Do not disclose whether an email is registered.
        if (!$customer) return response()->json(['message' => 'If an active account exists for this email, a reset code has been sent.']);

        $id = (int) $customer->id;
        $throttleKey = 'customer_password_reset_sent:' . $id;
        if (Cache::has($throttleKey)) return response()->json(['message' => 'Please wait before requesting another reset code.'], 429);

        $code = (string) random_int(100000, 999999);
        Cache::put('customer_password_reset:' . $id, [
            'hash' => hash('sha256', $code),
            'email' => $email,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ], now()->addMinutes(10));
        Cache::put($throttleKey, true, now()->addSeconds(60));

        try {
            Mail::html('<div style="font-family:Arial,sans-serif"><h2>Password reset</h2><p>Your Midbrains Ecommerce password reset code is:</p><h1 style="letter-spacing:8px">' . e($code) . '</h1><p>This code expires in 10 minutes. If you did not request it, ignore this email.</p></div>', function ($message) use ($email) {
                $message->to($email)->subject('Reset your Midbrains Ecommerce password');
            });
        } catch (\Throwable $e) {
            Cache::forget('customer_password_reset:' . $id);
            Cache::forget($throttleKey);
            report($e);
            return response()->json(['message' => 'Unable to send the reset code right now. Please try again later.'], 503);
        }

        return response()->json(['message' => 'If an active account exists for this email, a reset code has been sent.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'otp' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
        $email = mb_strtolower(trim($data['email']));
        $db = DB::connection();
        $customer = $db->table('user')->whereRaw('LOWER(email) = ?', [$email])->where('typ', '3')->where('status', '1')->first();
        if (!$customer) return response()->json(['message' => 'The reset code is invalid or expired.'], 422);

        $id = (int) $customer->id;
        $key = 'customer_password_reset:' . $id;
        $stored = Cache::get($key);
        if (
            !$stored || (int) ($stored['expires_at'] ?? 0) < now()->timestamp
            || !hash_equals((string) ($stored['email'] ?? ''), $email)
            || !hash_equals((string) ($stored['hash'] ?? ''), hash('sha256', (string) $data['otp']))
        ) {
            return response()->json(['message' => 'The reset code is invalid or expired.'], 422);
        }

        $db->table('user')->where('id', $id)->update(['pass_word' => Hash::make($data['password'])]);
        Cache::forget($key);
        Cache::forget('customer_password_reset_sent:' . $id);
        // Password reset revokes the current browser session as a precaution.
        $request->session()->forget(['legacy_customer_id', 'pending_email_customer_id']);
        $request->session()->regenerate();

        return response()->json(['message' => 'Password reset successfully. Please sign in with your new password.']);
    }

    public function show(Request $request): JsonResponse
    {
        $id = $this->customerId($request);
        if (!$id) return response()->json(['authenticated' => false]);

        $db = DB::connection();
        $customer = $db->table('user')->where('id', $id)->where('typ', '3')->where('status', '1')->first();
        if (!$customer) {
            $request->session()->forget('legacy_customer_id');
            return response()->json(['authenticated' => false]);
        }

        $addresses = $db->table('address')->where('user_id', (string) $id)->where('status', '1')->orderByDesc('id')->get([
            'id',
            'name',
            'mobile',
            'add1',
            'add2',
            'city',
            'state_id',
            'country_id',
            'zip',
            'email',
            'is_default'
        ]);
        $orders = $db->table('order_table as o')->leftJoin('address as a', 'a.id', '=', 'o.address_id')
            ->where('o.user_id', (string) $id)->orderByDesc('o.id')->limit(30)
            ->get(['o.id', 'o.order_id', 'o.amt', 'o.discount', 'o.coopan_code', 'o.shipping', 'o.gst', 'o.date', 'o.status', 'o.status2', 'o.paymode', 'a.name as recipient']);

        return response()->json([
            'authenticated' => true,
            'customer' => ['id' => $id, 'name' => $customer->name, 'mobile' => $customer->mobile, 'email' => $customer->email],
            'addresses' => $addresses,
            'orders' => $orders,
        ]);
    }


    /** Paginated order history for the signed-in customer. */
    public function listOrders(Request $request): JsonResponse
    {
        $customerId = $this->customerId($request);
        if (!$customerId) {
            return response()->json(['message' => 'Please sign in to view your orders.'], 401);
        }

        $query = DB::connection()->table('order_table as o')
            ->leftJoin('address as a', 'a.id', '=', 'o.address_id')
            ->where('o.user_id', (string) $customerId);

        if ($request->filled('q')) {
            $term = '%' . trim((string) $request->query('q')) . '%';
            $query->where('o.order_id', 'like', $term);
        }

        $status = (string) $request->query('status', 'all');
        if ($status === 'cancelled') {
            $query->where('o.is_cancelled', '1');
        } elseif ($status === 'pending') {
            $query->where('o.status', '1')->where(function ($q) {
                $q->whereNull('o.is_cancelled')->orWhere('o.is_cancelled', '!=', '1');
            });
        } elseif ($status === 'processing') {
            $query->whereIn('o.status', '3')->where(function ($q) {
                $q->whereNull('o.is_cancelled')->orWhere('o.is_cancelled', '!=', '1');
            });
        } elseif ($status === 'delivered') {
            $query->where('o.status', '4')->where(function ($q) {
                $q->whereNull('o.is_cancelled')->orWhere('o.is_cancelled', '!=', '1');
            });
        }

        $orders = $query->orderByDesc('o.id')->paginate(10, [
            'o.id',
            'o.order_id',
            'o.amt',
            'o.discount',
            'o.coopan_code',
            'o.shipping',
            'o.gst',
            'o.date',
            'o.status',
            'o.status2',
            'o.paymode',
            'a.name as recipient',
        ]);

        return response()->json([
            'data' => $orders->items(),
            'current_page' => $orders->currentPage(),
            'last_page' => $orders->lastPage(),
            'total' => $orders->total(),
            'per_page' => $orders->perPage(),
        ]);
    }

    /** Return a single order and its purchased variant lines for the signed-in owner only. */
    public function orderDetails(Request $request, int $orderId): JsonResponse
    {
        $customerId = $this->customerId($request);
        if (!$customerId) {
            return response()->json(['message' => 'Please sign in to view this order.'], 401);
        }

        $db = DB::connection();
        $order = $db->table('order_table as o')
            ->leftJoin('address as a', 'a.id', '=', 'o.address_id')
            ->where('o.id', $orderId)
            ->where('o.user_id', (string) $customerId)
            ->first([
                'o.id',
                'o.order_id',
                'o.amt',
                'o.discount',
                'o.coopan_code',
                'o.shipping',
                'o.gst',
                'o.date',
                'o.status',
                'o.status2',
                'o.paymode',
                'o.pay_id',
                'o.address_id',
                'o.tracking_courier',
                'o.tracking_number',
                'o.tracking_url',
                'o.shipped_at',
                'o.customer_cancel_reason',
                'o.cancelled_at',
                'o.refund_status',
                'o.is_cancelled',
                'o.delivered_on',
                'a.name as recipient_name',
                'a.mobile as recipient_mobile',
                'a.email as recipient_email',
                'a.add1 as address1',
                'a.add2 as address2',
                'a.city',
                'a.state_id as state',
                'a.zip as pincode',
                'a.country_id as country',
            ]);

        if (!$order) {
            return response()->json(['message' => 'Order not found.'], 404);
        }

        // Legacy cart.product_id stores stock_table.id for purchased order lines.
        $items = $db->table('cart as c')
            ->leftJoin('stock_table as st', 'st.id', '=', 'c.product_id')
            ->leftJoin('product as p', 'p.id', '=', 'st.product_id')
            ->leftJoin('size as sz', 'sz.id', '=', 'st.size_id')
            ->leftJoin('color as cl', 'cl.id', '=', 'st.color_id')
            ->where('c.order_id', (string) $order->id)
            ->where('c.is_cancelled', '0')
            ->orderBy('c.id')
            ->get([
                'c.id',
                'c.quantity',
                'c.amt',
                'p.id as product_id',
                'st.id as variant_id',
                'p.product_name',
                'p.product_photo',
                'sz.size as size_label',
                'cl.name as color_label',
            ])
            ->map(function ($item) {
                $photo = trim((string) ($item->product_photo ?? ''));
                $item->image = $photo === '' ? null : (preg_match('/^https?:\/\//i', $photo) ? $photo : asset(ltrim($photo, '/')));
                $item->quantity = (int) $item->quantity;
                $item->unit_price = (float) $item->amt;
                $item->line_total = $item->quantity * $item->unit_price;
                $item->variant_label = collect([$item->size_label, $item->color_label])->filter(fn($v) => filled($v))->implode(' · ');
                unset($item->product_photo, $item->size_label, $item->color_label, $item->amt);
                return $item;
            });

        return response()->json([
            'order' => [
                'id' => (int) $order->id,
                'order_id' => $order->order_id,
                'date' => $order->date,
                'status' => $order->status,
                'status_label' => $order->status2 ?: 'Processing',
                'is_cancelled' => (string) ($order->is_cancelled ?? '0') === '1',
                'tracking' => [
                    'courier' => $order->tracking_courier ?? null,
                    'number' => $order->tracking_number ?? null,
                    'url' => in_array(strtolower((string) parse_url((string) ($order->tracking_url ?? ''), PHP_URL_SCHEME)), ['http', 'https'], true) ? $order->tracking_url : null,
                    'shipped_at' => $order->shipped_at ?? null,
                ],
                'cancellation' => [
                    'reason' => $order->customer_cancel_reason ?? null,
                    'cancelled_at' => $order->cancelled_at ?? null,
                    'refund_status' => $order->refund_status ?? null,
                ],
                'timeline' => $this->orderTimeline((string) $order->status, (string) ($order->is_cancelled ?? '0'), $order->date, $order->shipped_at ?? null, $order->delivered_on ?? null),
                'payment_method' => $order->paymode ?: 'Not specified',
                'payment_reference' => $order->pay_id,
                'subtotal' => (float) $order->amt,
                'discount' => (float) $order->discount,
                'coupon_code' => $order->coopan_code,
                'shipping' => (float) $order->shipping,
                'tax' => (float) $order->gst,
                'total' => (float) $order->amt - (float) $order->discount + (float) $order->shipping + (float) $order->gst,
                'address' => [
                    'name' => $order->recipient_name,
                    'mobile' => $order->recipient_mobile,
                    'email' => $order->recipient_email,
                    'address1' => $order->address1,
                    'address2' => $order->address2,
                    'city' => $order->city,
                    'state' => $order->state,
                    'pincode' => $order->pincode,
                    'country' => $order->country,
                ],
                'items' => $items,
            ],
        ]);
    }

    private function orderTimeline(string $status, string $cancelled, $placedAt, $shippedAt = null, $deliveredAt = null): array
    {
        if ($cancelled === '1') {
            return [
                ['key' => 'placed', 'label' => 'Order placed', 'done' => true, 'date' => $placedAt],
                ['key' => 'cancelled', 'label' => 'Order cancelled', 'done' => true, 'date' => null],
            ];
        }

        $level = max(1, min(4, (int) $status));
        return [
            ['key' => 'placed', 'label' => 'Order placed', 'done' => $level >= 1, 'date' => $placedAt],
            ['key' => 'confirmed', 'label' => 'Confirmed', 'done' => $level >= 2, 'date' => null],
            ['key' => 'processing', 'label' => 'Processing', 'done' => $level >= 3, 'date' => $shippedAt],
            ['key' => 'delivered', 'label' => 'Delivered', 'done' => $level >= 4, 'date' => $deliveredAt],
        ];
    }

    /** Cancel a customer's own order while it is still in the placed state. */
    public function cancelOrder(Request $request, int $orderId): JsonResponse
    {
        $customerId = $this->customerId($request);
        if (!$customerId) {
            return response()->json(['message' => 'Please sign in to cancel this order.'], 401);
        }

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $db = DB::connection();
        try {
            $db->transaction(function () use ($db, $customerId, $orderId, $data) {
                $order = $db->table('order_table')
                    ->where('id', $orderId)
                    ->where('user_id', (string) $customerId)
                    ->lockForUpdate()
                    ->first();

                if (!$order) {
                    throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('Order not found.');
                }

                if ((string) $order->is_cancelled === '1') {
                    throw ValidationException::withMessages(['order' => 'This order has already been cancelled.']);
                }

                // Legacy status values: 1=placed, 2=accepted, 3=processing, 4=complete.
                // Customer self-cancellation is allowed only before the order is accepted.
                if ((string) $order->status !== '1') {
                    throw ValidationException::withMessages(['order' => 'This order can no longer be cancelled online. Please contact customer support.']);
                }

                $lines = $db->table('cart')
                    ->where('order_id', (string) $order->id)
                    ->where('user_id', (string) $customerId)
                    ->where('is_cancelled', '0')
                    ->lockForUpdate()
                    ->get(['id', 'product_id', 'quantity']);

                foreach ($lines as $line) {
                    $stockId = (int) $line->product_id;
                    $quantity = max(0, (int) $line->quantity);
                    if ($stockId > 0 && $quantity > 0) {
                        $stock = $db->table('stock_table')->where('id', $stockId)->lockForUpdate()->first();
                        if ($stock) {
                            $db->table('stock_table')->where('id', $stockId)->increment('stock_left', $quantity);
                        }
                    }
                }

                $db->table('cart')
                    ->where('order_id', (string) $order->id)
                    ->where('user_id', (string) $customerId)
                    ->where('is_cancelled', '0')
                    ->update([
                        'is_cancelled' => '1',
                        'resone_cancelled' => trim((string) ($data['reason'] ?? 'Cancelled by customer')),
                    ]);

                $isCod = stripos((string) $order->paymode, 'cod') !== false
                    || stripos((string) $order->paymode, 'cash') !== false;
                $db->table('order_table')->where('id', $order->id)->update([
                    'is_cancelled' => '1',
                    'status2' => 'Cancelled',
                    'customer_cancel_reason' => trim((string) ($data['reason'] ?? '')),
                    'cancelled_at' => now(),
                    'refund_status' => $isCod ? 'not_required' : 'pending',
                ]);
            });
        } catch (ValidationException $e) {
            throw $e;
        }

        return response()->json([
            'message' => 'Your order has been cancelled successfully. Stock has been restored.',
            'refund_message' => 'If you paid online, your refund status will be updated separately.',
        ]);
    }

    /** Update the signed-in customer's editable profile fields. */
    public function updateProfile(Request $request): JsonResponse
    {
        $id = $this->customerId($request);
        if (!$id) return response()->json(['message' => 'Please sign in first.'], 401);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'mobile' => ['required', 'regex:/^[6-9][0-9]{9}$/'],
        ]);
        $db = DB::connection();
        $customer = $db->table('user')->where('id', $id)->where('typ', '3')->where('status', '1')->first();
        if (!$customer) {
            $request->session()->forget('legacy_customer_id');
            return response()->json(['message' => 'Customer account not found. Please sign in again.'], 401);
        }

        $mobileOwner = $db->table('user')->where('mobile', $data['mobile'])->where('typ', '3')->where('id', '<>', $id)->first();
        if ($mobileOwner) return response()->json(['message' => 'This mobile number is already associated with another account.'], 409);

        $db->table('user')->where('id', $id)->update([
            'name' => trim($data['name']),
            'mobile' => $data['mobile'],
        ]);

        return response()->json(['message' => 'Profile updated successfully.']);
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:190'],
        ]);
        $otp = $request->session()->get('checkout_otp');
        if (!$otp || empty($otp['verified']) || $otp['expires_at'] < now()->timestamp) {
            throw ValidationException::withMessages(['mobile' => 'Verify your mobile number first.']);
        }

        $db = DB::connection();
        $existing = $db->table('user')->where('mobile', $otp['mobile'])->where('typ', '3')->where('status', '1')->first();
        if ($existing) {
            $request->session()->regenerate();
            $request->session()->put('legacy_customer_id', (int) $existing->id);
            $claimedOrders = $this->claimGuestOrdersForVerifiedMobile((int) $existing->id, (string) $otp['mobile']);
            return response()->json([
                'message' => 'Welcome back. You are signed in.',
                'linked_guest_orders' => $claimedOrders,
            ]);
        }

        $id = $db->table('user')->insertGetId([
            'name' => $data['name'],
            'email' => $data['email'] ?? '',
            'mobile' => $otp['mobile'],
            // Passwordless accounts authenticate through mobile OTP in this storefront.
            'pass_word' => bin2hex(random_bytes(32)),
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
            'status' => '1',
        ]);
        $request->session()->regenerate();
        $request->session()->put('legacy_customer_id', (int) $id);
        $claimedOrders = $this->claimGuestOrdersForVerifiedMobile((int) $id, (string) $otp['mobile']);
        return response()->json([
            'message' => 'Your account has been created.',
            'linked_guest_orders' => $claimedOrders,
        ]);
    }

    public function addAddress(Request $request): JsonResponse
    {
        $id = $this->customerId($request);
        if (!$id) return response()->json(['message' => 'Please sign in first.'], 401);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'mobile' => ['required', 'regex:/^[6-9][0-9]{9}$/'],
            'email' => ['nullable', 'email', 'max:190'],
            'address1' => ['required', 'string', 'max:1000'],
            'address2' => ['nullable', 'string', 'max:1000'],
            'city' => ['required', 'string', 'max:150'],
            'state' => ['required', 'string', 'max:150'],
            'pincode' => ['required', 'regex:/^[0-9]{6}$/'],
        ]);
        $db = DB::connection();
        $isFirst = !$db->table('address')->where('user_id', (string) $id)->where('status', '1')->exists();
        $addressId = $db->table('address')->insertGetId([
            'status' => '1',
            'name' => $data['name'],
            'mobile' => $data['mobile'],
            'email' => $data['email'] ?? null,
            'add1' => $data['address1'],
            'add2' => $data['address2'] ?? '',
            'city' => $data['city'],
            'state_id' => $data['state'],
            'country_id' => 'India',
            'zip' => $data['pincode'],
            'user_id' => (string) $id,
            'tmp_no' => (string) random_int(100000, 999999),
            'is_default' => $isFirst ? 1 : 0,
        ]);
        return response()->json(['message' => 'Address saved.', 'address_id' => $addressId]);
    }

    public function updateAddress(Request $request, int $addressId): JsonResponse
    {
        $id = $this->customerId($request);
        if (!$id) return response()->json(['message' => 'Please sign in first.'], 401);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'mobile' => ['required', 'regex:/^[6-9][0-9]{9}$/'],
            'email' => ['nullable', 'email', 'max:190'],
            'address1' => ['required', 'string', 'max:1000'],
            'address2' => ['nullable', 'string', 'max:1000'],
            'city' => ['required', 'string', 'max:150'],
            'state' => ['required', 'string', 'max:150'],
            'pincode' => ['required', 'regex:/^[0-9]{6}$/'],
        ]);
        $updated = DB::connection()->table('address')->where('id', $addressId)
            ->where('user_id', (string) $id)->where('status', '1')->update([
                'name' => $data['name'],
                'mobile' => $data['mobile'],
                'email' => $data['email'] ?? null,
                'add1' => $data['address1'],
                'add2' => $data['address2'] ?? '',
                'city' => $data['city'],
                'state_id' => $data['state'],
                'zip' => $data['pincode'],
            ]);
        if (!$updated) return response()->json(['message' => 'Address not found or unchanged.'], 404);
        return response()->json(['message' => 'Address updated.']);
    }

    public function deleteAddress(Request $request, int $addressId): JsonResponse
    {
        $id = $this->customerId($request);
        if (!$id) return response()->json(['message' => 'Please sign in first.'], 401);
        $db = DB::connection();
        $address = $db->table('address')->where('id', $addressId)->where('user_id', (string) $id)->where('status', '1')->first();
        if (!$address) return response()->json(['message' => 'Address not found.'], 404);
        $db->table('address')->where('id', $addressId)->update(['status' => '0', 'is_default' => 0]);
        if ((int) ($address->is_default ?? 0) === 1) {
            $next = $db->table('address')->where('user_id', (string) $id)->where('status', '1')->orderByDesc('id')->first();
            if ($next) $db->table('address')->where('id', $next->id)->update(['is_default' => 1]);
        }
        return response()->json(['message' => 'Address removed.']);
    }

    public function setDefaultAddress(Request $request, int $addressId): JsonResponse
    {
        $id = $this->customerId($request);
        if (!$id) return response()->json(['message' => 'Please sign in first.'], 401);
        $db = DB::connection();
        $address = $db->table('address')->where('id', $addressId)->where('user_id', (string) $id)->where('status', '1')->first();
        if (!$address) return response()->json(['message' => 'Address not found.'], 404);
        $db->transaction(function () use ($db, $id, $addressId) {
            $db->table('address')->where('user_id', (string) $id)->where('status', '1')->update(['is_default' => 0]);
            $db->table('address')->where('id', $addressId)->where('user_id', (string) $id)->update(['is_default' => 1]);
        });
        return response()->json(['message' => 'Default address updated.']);
    }

    public function logout(Request $request): JsonResponse
    {
        // Preserve guest cart and checkout data while rotating the session identifier.
        $request->session()->forget(['legacy_customer_id', 'pending_email_customer_id']);
        $request->session()->regenerate();
        $request->session()->regenerateToken();
        return response()->json(['message' => 'You have been signed out.', 'authenticated' => false]);
    }

    /** POST /react-api/account/email-otp/send-login */
    public function sendLoginOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
        ]);

        $email = mb_strtolower(trim($data['email']));

        $customer = DB::connection()->table('user')
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('typ', '3')
            ->first();

        // Generic response avoids disclosing registered email addresses.
        if (!$customer) {
            return response()->json([
                'message' => 'If an account exists for this email, a verification code has been sent.',
            ]);
        }

        $request->session()->put('pending_email_customer_id', (int) $customer->id);

        try {
            $this->deliverEmailOtp(
                (int) $customer->id,
                (string) $customer->email,
                (string) $customer->name
            );
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Unable to send the verification code right now. Please try again later.',
            ], 429);
        }

        return response()->json([
            'message' => 'A verification code has been sent to your email.',
            'pending' => true,
        ]);
    }
}
