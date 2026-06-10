<?php

namespace Modules\Gateways\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Validator;
use Modules\UserManagement\Entities\UserAccount;

class MockWaveController extends Controller
{
    /**
     * Endpoint to credit a user's wallet for testing (mock Wave)
     * POST /api/v1/mock-wave/recharge
     */
    public function recharge(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|string',
            'amount' => 'required|numeric|gt:0',
            'wave_number' => 'nullable|digits:10'
        ]);

        if ($validator->fails()) {
            return response()->json([ 'status' => 'error', 'errors' => $validator->errors() ], 400);
        }

        // Use existing helper to add wallet fund (customerWalletUpdate)
            try {
                $data = [
                    'payment_amount' => (float)$request->amount,
                    'payer_id' => $request->user_id,
                    // store wave number as reference for later real integration
                    'reference' => $request->input('wave_number') ? ('WAVE-' . $request->input('wave_number')) : null,
                ];
                if (function_exists('customerWalletUpdate')) {
                    customerWalletUpdate($data);
                    // fetch updated balance to return to client
                    $customer = UserAccount::where('user_id', $data['payer_id'])->first();
                    $balance = $customer?->wallet_balance ?? null;
                    return response()->json(responseFormatter(DEFAULT_200, ['message' => translate('wallet_credit_success'), 'wallet_balance' => $balance]), 200);
                }
                return response()->json(responseFormatter(constant: [
                    'response_code' => 'helper_not_available',
                    'message' => 'customerWalletUpdate helper not available'
                ]), 500);
            } catch (\Throwable $e) {
                return response()->json(responseFormatter(constant: DEFAULT_400, errors: [['code' => 'mock_recharge_failed', 'message' => $e->getMessage()]]), 400);
        }
    }
}
