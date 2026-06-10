<?php

namespace Modules\UserManagement\Http\Controllers\Api\Driver;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\AdminModule\Entities\AdminNotification;
use Modules\TransactionManagement\Traits\TransactionTrait;
use Modules\UserManagement\Service\Interfaces\UserAccountServiceInterface;
use Modules\UserManagement\Service\Interfaces\WithdrawMethodServiceInterface;
use Modules\UserManagement\Service\Interfaces\WithdrawRequestServiceInterface;
use Modules\UserManagement\Transformers\WithdrawMethodResource;
use Modules\UserManagement\Transformers\WithdrawRequestResource;

class WithdrawController extends Controller
{
    use TransactionTrait;

    protected $withdrawMethodService;
    protected $withdrawRequestService;
    protected $userAccountService;

    public function __construct(WithdrawMethodServiceInterface $withdrawMethodService, WithdrawRequestServiceInterface $withdrawRequestService, UserAccountServiceInterface $userAccountService)
    {
        $this->withdrawMethodService = $withdrawMethodService;
        $this->withdrawRequestService = $withdrawRequestService;
        $this->userAccountService = $userAccountService;
    }

    /**
     * Display a listing of the resource.
     * @param Request $request
     * @return JsonResponse
     */
    public function methods(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'limit' => 'required|integer',
            'offset' => 'required|integer',
        ]);
        if ($validator->fails()) {

            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 403);
        }
        $method = $this->withdrawMethodService->getBy(criteria: ['is_active' => 1], limit: $request->limit, offset: $request->offset);
        $method = WithdrawMethodResource::collection($method);

        return response()->json(responseFormatter(constant: DEFAULT_200, content: $method, limit: $request->limit, offset: $request->offset));

    }

    /**
     * Show the form for creating a new resource.
     * @param Request $request
     * @return JsonResponse
     */
    public function create(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'withdraw_method' => 'required',
            'amount' => 'required|numeric|min:1',
            'note' => 'nullable|string'
        ]);
        if ($validator->fails()) {

            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 403);
        }
        if (auth()->user()->user_type != 'driver') {

            return response()->json(responseFormatter(DEFAULT_403), 403);
        }
        $method = $this->withdrawMethodService->findOne(id: $request->withdraw_method);
        $values = $request->all();

        $data = [];
        // if method has defined fields, ensure required ones are present
        if (!empty($method?->method_fields) && is_array($method->method_fields)) {
            foreach ($method->method_fields as $fieldMeta) {
                $inputName = $fieldMeta['input_name'] ?? null;
                $isRequired = isset($fieldMeta['is_required']) ? (bool)$fieldMeta['is_required'] : false;
                if ($inputName) {
                    if ($isRequired && !key_exists($inputName, $values)) {
                        return response()->json(responseFormatter(constant: DEFAULT_400, errors: [[
                            'code' => 'withdraw_method_field_required',
                            'message' => translate('Field') . ' ' . ($fieldMeta['label'] ?? $inputName) . ' ' . translate('is required')
                        ]]), 400);
                    }
                    if (key_exists($inputName, $values)) {
                        $data[$inputName] = $values[$inputName];
                    }
                }
            }
        }
        $user = auth('api')->user();
        $account = $user->userAccount;
        if (($account?->receivable_balance - $account?->payable_balance) < $request->amount) {
            return response()->json(responseFormatter(INSUFFICIENT_FUND_403), 403);
        }

        DB::beginTransaction();
        $attributes = [
            'user_id' => $user->id,
            'amount' => $request->amount,
            'method_id' => $request->withdraw_method,
            'method_fields' => $data,
        ];
        if (!is_null($request->note)) {
            $attributes['driver_note'] = $request->note;
        }
        $attribute = $this->withdrawRequestService->create(data: $attributes);
        AdminNotification::query()->create([
            'model' => 'withdraw_request',
            'model_id' => $attribute->id,
            'message' => 'new_driver_withdraw_request',
            'is_seen' => 0,
        ]);
        if ($account?->payable_balance == 0){
            $this->withdrawRequestWithoutAdjustTransaction($user, $request->amount, $attribute);
        }
        if ($account?->payable_balance > 0 && $account?->receivable_balance > $account?->payable_balance){
            $this->withdrawRequestWithAdjustTransaction($user, $request->amount, $attribute);
        }
        DB::commit();

        return response()->json(responseFormatter(WITHDRAW_REQUEST_200));
    }

    public function getPendingWithdrawRequests(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'limit' => 'required|integer',
            'offset' => 'required|integer',
        ]);
        if ($validator->fails()) {

            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 403);
        }
        $criteria = [
            'user_id' => auth()->id()
        ];
        $whereInCriteria = [
            'status' => [PENDING, APPROVED, DENIED]
        ];
        $withdrawRequests = $this->withdrawRequestService->getBy(criteria: $criteria, whereInCriteria: $whereInCriteria, orderBy: ['created_at' => 'desc'], limit: $request->limit, offset: $request->offset);
        $withdrawRequests = WithdrawRequestResource::collection($withdrawRequests);

        return response()->json(responseFormatter(constant: DEFAULT_200, content: $withdrawRequests, limit: $request->limit, offset: $request->offset,));
    }

    public function getSettledWithdrawRequests(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'limit' => 'required|integer',
            'offset' => 'required|integer',
        ]);
        if ($validator->fails()) {

            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 403);
        }
        $criteria = [
            'user_id' => auth()->id(),
            'status' => SETTLED
        ];
        $withdrawRequests = $this->withdrawRequestService->getBy(criteria: $criteria, orderBy: ['created_at' => 'desc'], limit: $request->limit, offset: $request->offset);
        $withdrawRequests = WithdrawRequestResource::collection($withdrawRequests);

        return response()->json(responseFormatter(constant: DEFAULT_200, content: $withdrawRequests, limit: $request->limit, offset: $request->offset));
    }
}
