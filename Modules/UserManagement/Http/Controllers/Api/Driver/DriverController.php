<?php

namespace Modules\UserManagement\Http\Controllers\Api\Driver;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\AdminModule\Entities\AdminNotification;
use Modules\BusinessManagement\Service\Interfaces\SettingServiceInterface;
use Modules\Gateways\Library\Payer;
use Modules\Gateways\Library\Payment as PaymentInfo;
use Modules\Gateways\Library\Receiver;
use Modules\Gateways\Traits\Payment;
use Modules\TripManagement\Service\Interfaces\TripRequestServiceInterface;
use Modules\TripManagement\Transformers\TripRequestResource;
use Modules\TransactionManagement\Entities\Transaction;
use Modules\UserManagement\Entities\DriverDetail;
use Modules\UserManagement\Entities\DriverForfaitSubscription;
use Modules\UserManagement\Entities\UserAccount;
use Modules\UserManagement\Entities\User;
use Modules\UserManagement\Http\Requests\UserProfileUpdateApiRequest;
use Modules\UserManagement\Service\Interfaces\DriverDetailServiceInterface;
use Modules\UserManagement\Service\Interfaces\DriverServiceInterface;
use Modules\UserManagement\Service\Interfaces\DriverTimeLogServiceInterface;
use Modules\UserManagement\Transformers\DriverResource;
use Modules\UserManagement\Transformers\DriverTimeLogResource;
use Modules\VehicleManagement\Entities\VehicleCategory;

class DriverController extends Controller
{
    use Payment;

    protected $driverService;
    protected $driverDetailService;
    protected $driverTimeLogService;
    protected $tripRequestService;
    protected $settingsService;

    public function __construct(DriverServiceInterface        $driverService, DriverDetailServiceInterface $driverDetailService,
                                DriverTimeLogServiceInterface $driverTimeLogService, TripRequestServiceInterface $tripRequestService,
                                SettingServiceInterface       $settingService)
    {
        $this->driverService = $driverService;
        $this->driverDetailService = $driverDetailService;
        $this->driverTimeLogService = $driverTimeLogService;
        $this->tripRequestService = $tripRequestService;
        $this->settingsService = $settingService;
    }

    public function profileInfo(Request $request): JsonResponse
    {
        if ($request->user()->user_type == DRIVER) {

            $relations = [
                'level', 'vehicle', 'vehicle.brand', 'vehicle.model', 'vehicle.category', 'vehicle.categories', 'driverDetails', 'userAccount', 'latestTrack', 'receivedReviews'];
            $withAvgRelations = [
                ['receivedReviews', 'rating']
            ];
            $withCountQuery = [
                'receivedReviews' => [],
            ];

            $driver = $this->driverService->findOneBy(criteria: ['id' => auth()->user()->id], withAvgRelations: $withAvgRelations, relations: $relations, withCountQuery: $withCountQuery);
            $driver = DriverResource::make($driver);

            return response()->json(responseFormatter(DEFAULT_200, $driver), 200);
        }
        return response()->json(responseFormatter(DEFAULT_401), 401);
    }

    public function pricingOptions(Request $request): JsonResponse
    {
        if ($request->user()->user_type != DRIVER) {
            return response()->json(responseFormatter(DEFAULT_401), 401);
        }

        $driver = $this->driverService->findOneBy(criteria: ['id' => auth('api')->id()], relations: ['driverDetails', 'vehicle.category', 'vehicle.categories', 'userAccount']);
        $vehicleCategoryIds = $driver?->vehicle?->categories?->pluck('id')?->toArray();
        if (empty($vehicleCategoryIds)) {
            $vehicleCategoryIds = array_filter([$driver?->vehicle?->category_id]);
        }

        $orderedCategories = VehicleCategory::query()
            ->select(['id', 'name', 'montant', 'ordre_priorite'])
            ->whereIn('id', $vehicleCategoryIds)
            ->orderBy('ordre_priorite')
            ->get();

        $orderedCategoryIds = $orderedCategories->pluck('id')->values()->toArray();
        $forfait1Amount = (double)($orderedCategories->take(1)->sum('montant'));
        $forfait2Amount = (double)($orderedCategories->take(2)->sum('montant'));
        $forfait3Amount = (double)($orderedCategories->take(3)->sum('montant'));

        $commissionRates = businessConfig('driver_commission_rate_by_category', BUSINESS_SETTINGS)?->value ?? [];
        $defaultCommissionRate = (double)(businessConfig('trip_commission', BUSINESS_SETTINGS)?->value ?? 0);

        $data = [
            'is_enabled' => (int)(businessConfig('driver_pricing_mode_enabled', BUSINESS_SETTINGS)?->value ?? 1),
            'current_mode' => $driver?->driverDetails?->pricing_mode ?? 'commission',
            'active_forfait_plan' => $driver?->driverDetails?->forfait_plan,
            'forfait_expires_at' => $driver?->driverDetails?->forfait_expires_at,
            'forfait_categories' => $driver?->driverDetails?->forfait_categories ?? [],
            'forfait_amounts' => [
                'eco' => $forfait1Amount,
                'eco_confort' => $forfait2Amount,
                'eco_confort_premium' => $forfait3Amount,
            ],
            'commission_rates_by_category' => collect($vehicleCategoryIds)->mapWithKeys(function ($categoryId) use ($commissionRates, $defaultCommissionRate) {
                return [$categoryId => (double)($commissionRates[$categoryId] ?? $defaultCommissionRate)];
            }),
            'wallet_balance' => (double)($driver?->userAccount?->wallet_balance ?? 0),
            'vehicle_category_ids' => $orderedCategoryIds,
            'vehicle_categories' => $orderedCategories->map(fn($category) => [
                'id' => $category->id,
                'name' => $category->name,
                'montant' => (double)($category->montant ?? 0),
                'ordre_priorite' => (int)($category->ordre_priorite ?? 1),
            ])->values(),
        ];

        return response()->json(responseFormatter(DEFAULT_200, $data), 200);
    }

    public function brandingOptions(Request $request): JsonResponse
    {
        if ($request->user()->user_type != DRIVER) {
            return response()->json(responseFormatter(DEFAULT_401), 401);
        }

        $driver = $this->driverService->findOneBy(
            criteria: ['id' => auth('api')->id()],
            relations: ['driverDetails']
        );

        $monthlyAmount = (double)(businessConfig('branding_monthly_amount', BUSINESS_SETTINGS)?->value ?? 5000);

        return response()->json(responseFormatter(DEFAULT_200, [
            'is_enabled' => (int)(businessConfig('branding_enabled', BUSINESS_SETTINGS)?->value ?? 1),
            'monthly_amount' => $monthlyAmount,
            'allowed_months' => [3, 6, 9, 12],
            'current_enabled' => (bool)($driver?->driverDetails?->branding_enabled ?? false),
            'current_months' => (int)($driver?->driverDetails?->branding_months ?? 0),
            'current_monthly_amount' => (double)($driver?->driverDetails?->branding_monthly_amount ?? $monthlyAmount),
            'current_total_amount' => (double)($driver?->driverDetails?->branding_total_amount ?? 0),
            'branding_started_at' => $driver?->driverDetails?->branding_started_at,
            'branding_expires_at' => $driver?->driverDetails?->branding_expires_at,
        ]), 200);
    }

    public function subscribeBranding(Request $request): JsonResponse
    {
        if ($request->user()->user_type != DRIVER) {
            return response()->json(responseFormatter(DEFAULT_401), 401);
        }

        $validator = Validator::make($request->all(), [
            'enabled' => 'required|boolean',
            'months' => 'required_if:enabled,1|nullable|integer|in:3,6,9,12',
        ]);

        if ($validator->fails()) {
            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 400);
        }

        $driver = $this->driverService->findOneBy(
            criteria: ['id' => auth('api')->id()],
            relations: ['driverDetails']
        );

        if (!$driver) {
            return response()->json(responseFormatter(DEFAULT_404), 404);
        }

        $details = $driver->driverDetails ?? new DriverDetail(['user_id' => $driver->id]);
        $monthlyAmount = (double)(businessConfig('branding_monthly_amount', BUSINESS_SETTINGS)?->value ?? 5000);
        $enabled = (bool)$request->boolean('enabled');

        if (!$enabled) {
            $details->branding_enabled = false;
            $details->branding_months = 0;
            $details->branding_monthly_amount = $monthlyAmount;
            $details->branding_total_amount = 0;
            $details->branding_started_at = null;
            $details->branding_expires_at = null;
            $details->save();

            return response()->json(responseFormatter(DEFAULT_200, [
                'enabled' => false,
                'monthly_amount' => $monthlyAmount,
                'months' => 0,
                'total_amount' => 0,
                'branding_started_at' => null,
                'branding_expires_at' => null,
            ]), 200);
        }

        $months = (int)$request->input('months');
        $totalAmount = round($monthlyAmount * $months, 2);
        $startedAt = now();
        $expiresAt = now()->copy()->addMonths($months);

        $details->branding_enabled = true;
        $details->branding_months = $months;
        $details->branding_monthly_amount = $monthlyAmount;
        $details->branding_total_amount = $totalAmount;
        $details->branding_started_at = $startedAt;
        $details->branding_expires_at = $expiresAt;
        $details->save();

        AdminNotification::query()->create([
            'model' => 'driver_branding',
            'model_id' => $driver->id,
            'message' => 'driver_branding_subscription_requested',
            'is_seen' => 0,
        ]);

        return response()->json(responseFormatter(DEFAULT_200, [
            'enabled' => true,
            'monthly_amount' => $monthlyAmount,
            'months' => $months,
            'total_amount' => $totalAmount,
            'branding_started_at' => $startedAt,
            'branding_expires_at' => $expiresAt,
        ]), 200);
    }

    public function selectPricingMode(Request $request): JsonResponse
    {
        if ($request->user()->user_type != DRIVER) {
            return response()->json(responseFormatter(DEFAULT_401), 401);
        }

        if (!(int)(businessConfig('driver_pricing_mode_enabled', BUSINESS_SETTINGS)?->value ?? 1)) {
            return response()->json(responseFormatter(constant: [
                'response_code' => 'driver_pricing_mode_disabled_403',
                'message' => translate('Driver pricing mode is disabled by admin'),
            ]), 403);
        }

        $validator = Validator::make($request->all(), [
            'mode' => 'required|in:commission,forfait',
            'category_ids' => 'required_if:mode,forfait|array|min:1',
            'category_ids.*' => 'uuid',
            'days' => 'nullable|integer|min:1'
        ]);

        if ($validator->fails()) {
            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 400);
        }

        $driver = $this->driverService->findOneBy(criteria: ['id' => auth('api')->id()], relations: ['driverDetails', 'vehicle.categories', 'vehicle.category', 'userAccount']);
        if (!$driver || !$driver->vehicle) {
            return response()->json(responseFormatter(constant: [
                'response_code' => 'vehicle_not_found_404',
                'message' => translate('Vehicle not found for this driver'),
            ]), 404);
        }

        $details = DriverDetail::query()->firstOrCreate(
            ['user_id' => $driver->id],
            ['pricing_mode' => 'commission']
        );

        if ($request->mode === 'commission') {
            $details->update([
                'pricing_mode' => 'commission',
                'forfait_plan' => null,
                'forfait_daily_amount' => 0,
                'forfait_categories' => null,
                'forfait_started_at' => null,
                'forfait_expires_at' => null,
            ]);

            return response()->json(responseFormatter(DEFAULT_UPDATE_200, [
                'mode' => 'commission',
            ]), 200);
        }

        $selectedCategoryIds = collect($request->category_ids)->unique()->values()->toArray();
        $vehicleCategoryIds = $driver->vehicle->categories?->pluck('id')->toArray();
        if (empty($vehicleCategoryIds)) {
            $vehicleCategoryIds = array_filter([$driver->vehicle->category_id]);
        }

        foreach ($selectedCategoryIds as $selectedCategoryId) {
            if (!in_array($selectedCategoryId, $vehicleCategoryIds)) {
                return response()->json(responseFormatter(constant: [
                    'response_code' => 'invalid_vehicle_category_403',
                    'message' => translate('Selected category is not assigned to this vehicle'),
                ]), 403);
            }
        }

        $selectedCategories = VehicleCategory::query()
            ->select(['id', 'montant', 'ordre_priorite'])
            ->whereIn('id', $selectedCategoryIds)
            ->get();

        if ($selectedCategories->count() !== count($selectedCategoryIds)) {
            return response()->json(responseFormatter(constant: [
                'response_code' => 'invalid_vehicle_category_403',
                'message' => translate('Selected category is invalid'),
            ]), 403);
        }

        $priorities = $selectedCategories
            ->pluck('ordre_priorite')
            ->map(fn($value) => (int)$value)
            ->sort()
            ->values();

        if ($priorities->count() > 1) {
            $isContiguous = ($priorities->last() - $priorities->first() + 1) === $priorities->count();
            if (!$isContiguous) {
                return response()->json(responseFormatter(constant: [
                    'response_code' => 'invalid_priority_order_403',
                    'message' => translate('For multiple categories, priority order must be contiguous'),
                ]), 403);
            }
        }

        $perDayAmount = (double)$selectedCategories->sum('montant');
        $categoryCount = $selectedCategories->count();
        $plan = $categoryCount >= 3 ? 'forfait_3' : ($categoryCount == 2 ? 'forfait_2' : 'forfait_1');

        $days = (int)($request->days ?? 1);
        if ($days < 1) $days = 1;
        $amount = $perDayAmount * $days; // total to charge now

        $driverAccount = UserAccount::query()->firstOrCreate(['user_id' => $driver->id]);
        if ((double)$driverAccount->wallet_balance < $amount) {
            return response()->json(responseFormatter(constant: [
                'response_code' => 'insufficient_wallet_balance_403',
                'message' => translate('Insufficient wallet balance for forfait activation'),
            ]), 403);
        }

        $adminUserId = User::where('user_type', ADMIN_USER_TYPES[0])->first()?->id;
        DB::beginTransaction();
        try {
            $driverAccount->wallet_balance -= $amount;

            // Auto-settle existing net payable when driver pays platform via forfait purchase.
            $netPayable = max(
                (double)$driverAccount->payable_balance - (double)$driverAccount->receivable_balance,
                0
            );
            $payableSettledAmount = min($amount, $netPayable);
            if ($payableSettledAmount > 0) {
                $driverAccount->payable_balance -= $payableSettledAmount;
            }

            $driverAccount->save();

            $previousExpiry = $details->forfait_expires_at;
            $hasActiveForfait =
                $details->pricing_mode === 'forfait' &&
                !is_null($details->forfait_expires_at) &&
                now()->lessThan($details->forfait_expires_at);

            $forfaitStartBase = $hasActiveForfait
                ? Carbon::parse($details->forfait_expires_at)
                : now();
            $newExpiry = (clone $forfaitStartBase)->addHours(24 * $days);

            $effectiveStartedAt = $hasActiveForfait && $details->forfait_started_at
                ? $details->forfait_started_at
                : now();

            $driverTransaction = new Transaction();
            $driverTransaction->attribute = 'driver_daily_forfait';
            $driverTransaction->attribute_id = $driver->id;
            $driverTransaction->debit = $amount;
            $driverTransaction->balance = $driverAccount->wallet_balance;
            $driverTransaction->user_id = $driver->id;
            $driverTransaction->account = 'wallet_balance';
            $driverTransaction->trx_type = 'Driver forfait package purchased';
            $driverTransaction->save();

            if ($adminUserId) {
                $adminAccount = UserAccount::query()->firstOrCreate(['user_id' => $adminUserId]);
                $adminAccount->received_balance += $amount;

                if ($payableSettledAmount > 0) {
                    $adminAccount->receivable_balance = max(
                        0,
                        (double)$adminAccount->receivable_balance - $payableSettledAmount
                    );
                }

                $adminAccount->save();

                $adminTransaction = new Transaction();
                $adminTransaction->attribute = 'driver_daily_forfait';
                $adminTransaction->attribute_id = $driver->id;
                $adminTransaction->credit = $amount;
                $adminTransaction->balance = $adminAccount->received_balance;
                $adminTransaction->user_id = $adminUserId;
                $adminTransaction->account = 'received_balance';
                $adminTransaction->trx_ref_id = $driverTransaction->id;
                $adminTransaction->trx_type = 'Driver forfait package income';
                $adminTransaction->save();

                if ($payableSettledAmount > 0) {
                    $driverSettlementTransaction = new Transaction();
                    $driverSettlementTransaction->attribute = 'forfait_payable_settlement';
                    $driverSettlementTransaction->attribute_id = $driver->id;
                    $driverSettlementTransaction->debit = $payableSettledAmount;
                    $driverSettlementTransaction->balance = $driverAccount->payable_balance;
                    $driverSettlementTransaction->user_id = $driver->id;
                    $driverSettlementTransaction->account = 'payable_balance';
                    $driverSettlementTransaction->trx_ref_id = $driverTransaction->id;
                    $driverSettlementTransaction->trx_type =
                        'Driver payable settled automatically from forfait payment';
                    $driverSettlementTransaction->save();

                    $adminSettlementTransaction = new Transaction();
                    $adminSettlementTransaction->attribute = 'forfait_payable_settlement';
                    $adminSettlementTransaction->attribute_id = $driver->id;
                    $adminSettlementTransaction->debit = $payableSettledAmount;
                    $adminSettlementTransaction->balance = $adminAccount->receivable_balance;
                    $adminSettlementTransaction->user_id = $adminUserId;
                    $adminSettlementTransaction->account = 'receivable_balance';
                    $adminSettlementTransaction->trx_ref_id =
                        $driverSettlementTransaction->id;
                    $adminSettlementTransaction->trx_type =
                        'Admin receivable reduced automatically by forfait payment';
                    $adminSettlementTransaction->save();
                }
            }

            DriverForfaitSubscription::query()->create([
                'user_id' => $driver->id,
                'plan' => $plan,
                'category_ids' => $selectedCategoryIds,
                'per_day_amount' => $perDayAmount,
                'days' => $days,
                'total_amount' => $amount,
                'previous_expires_at' => $previousExpiry,
                'starts_at' => $effectiveStartedAt,
                'expires_at' => $newExpiry,
            ]);

            $details->update([
                'pricing_mode' => 'forfait',
                'forfait_plan' => $plan,
                'forfait_daily_amount' => $perDayAmount,
                'forfait_categories' => $selectedCategoryIds,
                'forfait_started_at' => $effectiveStartedAt,
                'forfait_expires_at' => $newExpiry,
            ]);

            DB::commit();
        } catch (\Throwable $throwable) {
            DB::rollBack();

            return response()->json(responseFormatter(constant: DEFAULT_400, errors: [['code' => 'forfait_purchase_failed', 'message' => $throwable->getMessage()]]), 400);
        }

        return response()->json(responseFormatter(DEFAULT_UPDATE_200, [
            'mode' => 'forfait',
            'plan' => $plan,
            'amount' => $amount,
            'expires_at' => $details->forfait_expires_at,
        ]), 200);
    }

    public function forfaitSubscriptions(Request $request): JsonResponse
    {
        if ($request->user()->user_type != DRIVER) {
            return response()->json(responseFormatter(DEFAULT_401), 401);
        }

        $validator = Validator::make($request->all(), [
            'limit' => 'nullable|integer|min:1',
            'offset' => 'nullable|integer|min:1',
        ]);

        if ($validator->fails()) {
            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 400);
        }

        $limit = (int)($request->input('limit', 10));
        $offset = (int)($request->input('offset', 1));

        $query = DriverForfaitSubscription::query()
            ->where('user_id', auth('api')->id())
            ->orderByDesc('created_at');

        $total = $query->count();
        $items = $query
            ->forPage($offset, $limit)
            ->get();

        $transactions = $items->map(function (DriverForfaitSubscription $subscription) {
            return [
                'id' => $subscription->id,
                'attribute' => 'driver_daily_forfait',
                'attribute_id' => $subscription->user_id,
                'debit' => $subscription->total_amount,
                'credit' => 0,
                'balance' => null,
                'user_id' => $subscription->user_id,
                'account' => 'wallet_balance',
                'trx_ref_id' => null,
                'created_at' => $subscription->created_at,
                'recharge_date' => $subscription->starts_at,
                'expiry_date' => $subscription->expires_at,
                'days' => $subscription->days,
                'amount' => $subscription->total_amount,
                'forfait_recharge_at' => $subscription->starts_at,
                'forfait_expires_at' => $subscription->expires_at,
                'forfait_days' => $subscription->days,
                'forfait_amount' => $subscription->total_amount,
                'plan' => $subscription->plan,
                'category_ids' => $subscription->category_ids,
                'per_day_amount' => $subscription->per_day_amount,
                'previous_expires_at' => $subscription->previous_expires_at,
                'starts_at' => $subscription->starts_at,
                'expires_at' => $subscription->expires_at,
            ];
        });

        return response()->json(responseFormatter(DEFAULT_200, [
            'total_size' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'data' => $transactions,
        ]), 200);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function updateProfile(UserProfileUpdateApiRequest $request): JsonResponse
    {
        $this->driverService->update(id: $request->user()->id, data: $request->all());

        return response()->json(responseFormatter(DEFAULT_UPDATE_200), 200);
    }

    /**
     * @return JsonResponse
     */
    public function onlineStatus(): JsonResponse
    {
        $driver = auth()->user();
        $details = $this->driverDetailService->findOneBy(criteria: ['user_id' => $driver->id]);
        $attributes = [
            'column' => 'user_id',
            'is_online' => $details['is_online'] == 1 ? 0 : 1,
            'availability_status' => $details['is_online'] == 1 ? 'unavailable' : 'available',
        ];
        $this->driverService->update(data: $attributes, id: $driver->id);
        // Time log set into driver details
//        $this->details->setTimeLog(
//            driver_id:$driver->id,
//            date:date('Y-m-d'),
//            online:($details->is_online == 1 ? now() : null),
//            offline:($details->is_online == 1 ? null : now()),
//            activeLog:true
//        );

        return response()->json(responseFormatter(DEFAULT_STATUS_UPDATE_200));
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function myActivity(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'to' => 'required_with:from|date',
            'from' => 'required_with:to|date',
            'limit' => 'required|numeric',
            'offset' => 'required|numeric'
        ]);

        if ($validator->fails()) {

            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 400);
        }

        $user = auth()->user();
        $attributes = [
            'driver_id' => $user->id,
        ];

        $whereBetweenCriteria = [];
        if ($request['to']) {
            $from = Carbon::parse($request['from'])->startOfDay();
            $to = Carbon::parse($request['to'])->endOfDay();
            $whereBetweenCriteria = [
                'created_at' => [$from, $to],
            ];
        }

        $data = $this->driverTimeLogService->getBy(criteria: $attributes, whereBetweenCriteria: $whereBetweenCriteria, limit: $request['limit'], offset: $request['offset']);
        $activity = DriverTimeLogResource::collection($data);
        return response()->json(responseFormatter(DEFAULT_200, $activity, $request['limit'], $request['offset']), 200);

    }

    public function changeLanguage(Request $request): JsonResponse
    {
        if (auth('api')->user()) {
            $this->driverService->changeLanguage(id: auth('api')->user()->id, data: [
                'current_language_key' => $request->header('X-localization') ?? 'en'
            ]);
            return response()->json(responseFormatter(DEFAULT_200), 200);
        }
        return response()->json(responseFormatter(DEFAULT_404), 200);
    }

    public function incomeStatement(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'limit' => 'required|integer',
            'offset' => 'required|integer',
        ]);
        if ($validator->fails()) {

            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 403);
        }

        $criteria = [
            ['driver_id', '!=', null],
            'driver_id' => auth()->user()->id,
            'payment_status' => PAID,
        ];
        $incomeStatements = $this->tripRequestService->getBy(criteria: $criteria, limit: $request->limit, offset: $request->offset, orderBy: ['updated_at' => 'desc']);
        $incomeStatements = TripRequestResource::collection($incomeStatements);

        return response()->json(responseFormatter(constant: DEFAULT_200, content: $incomeStatements, limit: $request->limit, offset: $request->offset));
    }

    public function referralDetails(Request $request): JsonResponse
    {
        if ($request->user()->user_type == DRIVER) {
            $useCodeEarning = referralEarningSetting('use_code_earning', DRIVER)?->value;
            $data = [
                'referral_code' => auth()->user()->ref_code,
                'share_code_earning' => (double)referralEarningSetting('share_code_earning', DRIVER)?->value,
                'use_code_earning' => (double)referralEarningSetting('use_code_earning', DRIVER)?->value,
            ];
            return response()->json(responseFormatter(DEFAULT_200, $data), 200);

        }
        return response()->json(responseFormatter(DEFAULT_401), 401);
    }

    public function payDigitally(Request $request)
    {
        $minimumToPay = businessConfig('min_amount_to_pay')?->value ?? 1;
        $driver = $this->driverService->findOneBy(criteria: ['id' => $request->user_id], relations: ['userAccount']);
        $maximumToPay = $driver?->userAccount->payable_balance > $driver?->userAccount->receivable_balance ? ($driver?->userAccount->payable_balance - $driver?->userAccount->receivable_balance) : 1;
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|string',
            'amount' => 'required|numeric|gte:' . $minimumToPay . '|lte:' . $maximumToPay,
            'payment_method' => 'required|in:ssl_commerz,stripe,paypal,razor_pay,paystack,senang_pay,paymob_accept,flutterwave,paytm,paytabs,liqpay,mercadopago,bkash,fatoorah,xendit,amazon_pay,iyzi_pay,hyper_pay,foloosi,ccavenue,pvit,moncash,thawani,tap,viva_wallet,hubtel,maxicash,esewa,swish,momo,payfast,worldpay,sixcash,ssl_commerz,stripe,paypal,razor_pay,paystack,senang_pay,paymob_accept,flutterwave,paytm,paytabs,liqpay,mercadopago,bkash,fatoorah,xendit,amazon_pay,iyzi_pay,hyper_pay,foloosi,ccavenue,pvit,moncash,thawani,tap,viva_wallet,hubtel,maxicash,esewa,swish,momo,payfast,worldpay,sixcash'
        ]);

        if ($validator->fails()) {
            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 400);
        }

        $activePaymentGateway = $this->settingsService->findOneBy(criteria: ['key_name' => $request->payment_method, 'is_active' => 1]);

        if (empty($activePaymentGateway))
        {
            return redirect()->route('gateway-inactive');
        }

        $driver = $this->driverService->findOneBy(criteria: ['id' => $request->user_id], relations: ['userAccount']);
        $payer = new Payer(name: $driver?->first_name, email: $driver?->email, phone: $driver?->phone, address: '');

        $paymentInfo = new PaymentInfo(
            hook: 'driverDigitalPay',
            currencyCode: businessConfig('currency_code')?->value ?? 'USD',
            paymentMethod: $request->payment_method,
            paymentPlatform: 'mono',
            payerId: $driver->id,
            receiverId: '100',
            additionalData: [],
            paymentAmount: $request->amount,
            externalRedirectLink: null,
            attribute: 'pay_to_admin_digitally',
            attributeId: $driver?->userAccount->id
        );

        $receiverInfo = new Receiver('receiver_name', 'example.png');
        $redirectLink = $this->generate_link($payer, $paymentInfo, $receiverInfo);

        return redirect($redirectLink);
    }
}
