<?php

namespace App\Http\Controllers\MobileApi;

use App\Support\Delivery\PincodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PincodeController extends BaseController
{
    public function check(Request $request): JsonResponse
    {
        $data = $this->input($request, [
            'pincode' => ['required', 'string', 'regex:/^[0-9]{6}$/'],
        ]);

        $result = PincodeService::check($data['pincode']);

        return $this->ok(
            $result['serviceable']
                ? 'Delivery is available at this PIN code.'
                : 'Sorry, delivery is not available at this PIN code.',
            $result
        );
    }
}
