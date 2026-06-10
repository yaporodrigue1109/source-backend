<?php

namespace Modules\AuthManagement\Http\Controllers\Api;

use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterval;
use GuzzleHttp\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Kreait\Firebase\Factory;
use Throwable;
use Modules\AuthManagement\Http\Controllers\Api\New\Exception;
use Modules\AuthManagement\Http\Requests\AuthApiRequest;
use Modules\AuthManagement\Http\Requests\UserRegisterApiRequest;
use Modules\AuthManagement\Service\Interfaces\AuthServiceInterface;
use Modules\TransactionManagement\Traits\TransactionTrait;
use Modules\UserManagement\Service\Interfaces\CustomerAccountServiceInterface;
use Modules\UserManagement\Service\Interfaces\CustomerLevelServiceInterface;
use Modules\UserManagement\Service\Interfaces\CustomerServiceInterface;
use Modules\UserManagement\Service\Interfaces\DriverAccountServiceInterface;
use Modules\UserManagement\Service\Interfaces\DriverLevelServiceInterface;
use Modules\UserManagement\Service\Interfaces\DriverServiceInterface;
use Modules\UserManagement\Service\Interfaces\OtpVerificationServiceInterface;
use Modules\UserManagement\Service\Interfaces\ReferralCustomerServiceInterface;
use Modules\UserManagement\Service\Interfaces\ReferralDriverServiceInterface;

class AuthController extends Controller
{
    use TransactionTrait;

    protected $customerService;
    protected $driverService;
    protected $customerLevelService;
    protected $driverLevelService;
    protected $authService;
    protected $otpVerificationService;
    protected $referralCustomerService;
    protected $referralDriverService;
    protected $customerAccountService;
    protected $driverAccountService;

    public function __construct(
        CustomerServiceInterface         $customerService,
        DriverServiceInterface           $driverService,
        CustomerLevelServiceInterface    $customerLevelService,
        DriverLevelServiceInterface      $driverLevelService,
        AuthServiceInterface             $authService,
        OtpVerificationServiceInterface  $otpVerificationService,
        ReferralCustomerServiceInterface $referralCustomerService,
        ReferralDriverServiceInterface   $referralDriverService,
        CustomerAccountServiceInterface  $customerAccountService,
        DriverAccountServiceInterface    $driverAccountService
    )
    {
        $this->customerService = $customerService;
        $this->driverService = $driverService;
        $this->customerLevelService = $customerLevelService;
        $this->driverLevelService = $driverLevelService;
        $this->authService = $authService;
        $this->otpVerificationService = $otpVerificationService;
        $this->referralCustomerService = $referralCustomerService;
        $this->referralDriverService = $referralDriverService;
        $this->customerAccountService = $customerAccountService;
        $this->driverAccountService = $driverAccountService;
    }

    private function createFirebaseCustomTokenForUser(User $user): ?string
    {
        try {
            $serviceAccountKey = json_decode(
                businessConfig(key: SERVER_KEY, settingsType: NOTIFICATION_SETTINGS)?->value,
                true
            ) ?? [];

            if (empty($serviceAccountKey)) {
                return null;
            }

            $auth = (new Factory)
                ->withServiceAccount($serviceAccountKey)
                ->createAuth();

            return $auth->createCustomToken(
                $user->user_type . '_' . $user->id,
                [
                    'app_user_id' => (string) $user->id,
                    'user_type' => (string) $user->user_type,
                ]
            )->toString();
        } catch (Throwable $exception) {
            return null;
        }
    }

    public function register(UserRegisterApiRequest $request): JsonResponse
    {
        $route = str_contains($request->route()->getPrefix(), 'customer');
        $requestedType = $route ? CUSTOMER : DRIVER;

        // If this phone belongs to a permanently deleted account for the requested type, block signup.
        $deletedUser = User::withTrashed()
            ->where('phone', $request->phone)
            ->where('user_type', $requestedType)
            ->whereNotNull('deleted_at')
            ->first();
        if ($deletedUser) {
            return response()->json(responseFormatter(DEFAULT_USER_REMOVED_401), 401);
        }

        // Find only user of the requested panel type.
        $existingUser = User::query()
            ->where('phone', $request->phone)
            ->where('user_type', $requestedType)
            ->first();

        if (array_key_exists('referral_code', $request->all()) && $request->referral_code) {
            $referralUser = $route ? $this->customerService->findOneBy(criteria: ['ref_code' => $request->referral_code, 'user_type' => CUSTOMER]) : $this->driverService->findOneBy(criteria: ['ref_code' => $request->referral_code, 'user_type' => DRIVER]);
            if (!$referralUser) {
                return response()->json(responseFormatter(REFERRAL_CODE_NOT_MATCH_403), 403);
            }
        }
        if (!$route && !businessConfig('driver_self_registration')?->value) {
            return response()->json(responseFormatter(SELF_REGISTRATION_400), 403);
        }
        $firstLevel = $route ? $this->customerLevelService->findOneBy(['user_type' => CUSTOMER, 'sequence' => 1]) : $this->driverLevelService->findOneBy(['user_type' => DRIVER, 'sequence' => 1]);
        if (!$firstLevel) {

            return response()->json(responseFormatter(LEVEL_403), 403);
        }
        try {
            if (isset($existingUser) && !empty($existingUser)) {
                $user = $route
                    ? $this->customerService->update(id: $existingUser->id, data: $request->all())
                    : $this->driverService->update(id: $existingUser->id, data: $request->all());
            } else {
                $user = $route
                    ? $this->customerService->create($request->all())
                    : $this->driverService->create($request->all());
            }
        } catch (QueryException $exception) {
            if ((int)$exception->getCode() === 23000) {
                return response()->json(responseFormatter(DEFAULT_EXISTS_203), 409);
            }
            throw $exception;
        } catch (Throwable $exception) {
            return response()->json([
                'response_code' => 'registration_failed_500',
                'message' => 'Registration failed',
                'data' => null,
                'errors' => [[
                    'error_code' => 'REGISTRATION_EXCEPTION',
                    'message' => $exception->getMessage(),
                ]],
            ], 500);
        }

        // Attach categories if provided (expecting categorie_driver_ids as JSON array or array)
        if($user && $request->has('categorie_driver_ids')){
            $ids = $request->categorie_driver_ids;
            if(is_string($ids)){
                $ids = json_decode($ids, true);
            }
            if(is_array($ids)){
                $inserts = [];
                foreach($ids as $cId){
                    $inserts[] = ['user_id' => $user->id, 'categorie_driver_id' => $cId, 'created_at' => now(), 'updated_at' => now()];
                }
                if(!empty($inserts)){
                    // avoid duplicates: delete existing for this user
                    DB::table('user_categorie_driver')->where('user_id', $user->id)->delete();
                    DB::table('user_categorie_driver')->insert($inserts);
                }
            }
        }


        if (array_key_exists('referral_code', $request->all()) && $request->referral_code && $referralUser && $user) {
            if ($route) {
                if (referralEarningSetting('referral_earning_status', CUSTOMER)?->value) {
                    $referralCustomerData = [
                        'customer_id' => $user->id,
                        'ref_by' => $referralUser->id,
                        'ref_by_earning_amount' => (double)referralEarningSetting('share_code_earning', CUSTOMER)?->value,
                    ];
                    $useCodeEarning = referralEarningSetting('use_code_earning', CUSTOMER)?->value;
                    if ($useCodeEarning && array_key_exists('first_ride_discount_status', $useCodeEarning) && $useCodeEarning['first_ride_discount_status']) {
                        $referralCustomerData = array_merge($referralCustomerData, [
                            'customer_discount_amount' => array_key_exists('discount_amount', $useCodeEarning) && $useCodeEarning['discount_amount'] ? $useCodeEarning['discount_amount'] : 0,
                            'customer_discount_amount_type' => array_key_exists('discount_amount_type', $useCodeEarning) && $useCodeEarning['discount_amount_type'] ? $useCodeEarning['discount_amount_type'] : null,
                            'customer_discount_validity' => array_key_exists('discount_validity', $useCodeEarning) && $useCodeEarning['discount_validity'] ? $useCodeEarning['discount_validity'] : 0,
                            'customer_discount_validity_type' => $useCodeEarning['discount_validity'] && array_key_exists('discount_validity_type', $useCodeEarning) && $useCodeEarning['discount_validity_type'] ? $useCodeEarning['discount_validity_type'] : null,
                        ]);
                    }
                    $this->referralCustomerService->create($referralCustomerData);
                    $push = getNotification('someone_used_your_code');
                    sendDeviceNotification(fcm_token: $referralUser?->fcm_token,
                        title: translate(key: $push['title'], locale: $referralUser?->current_language_key),
                        description: textVariableDataFormat(value: $push['description'], locale: $referralUser?->current_language_key),
                        status: $push['status'],
                        ride_request_id: $referralUser?->id,
                        notification_type: 'referral_code',
                        action: $push['action'],
                        user_id: $referralUser?->id
                    );
                }
            } else if (referralEarningSetting('referral_earning_status', DRIVER)?->value) {
                $referralDriverData = [
                    'driver_id' => $user->id,
                    'ref_by' => $referralUser->id,
                    'ref_by_earning_amount' => (double)referralEarningSetting('share_code_earning', DRIVER)?->value,
                    'driver_earning_amount' => (double)referralEarningSetting('use_code_earning', DRIVER)?->value,
                    'is_used' => true
                ];
                $referralDriver = $this->referralDriverService->create($referralDriverData);


                #TODO
                if ($referralDriver?->ref_by_earning_amount && $referralDriver?->ref_by_earning_amount > 0) {
                    $this->driverReferralEarningTransaction($referralUser, $referralDriver?->ref_by_earning_amount);
                    $push = getNotification('referral_reward_received');
                    sendDeviceNotification(fcm_token: $referralUser?->fcm_token,
                        title: translate(key: $push['title'], locale: $referralUser?-> current_language_key),
                        description: textVariableDataFormat(value: $push['description'], referralRewardAmount: getCurrencyFormat($referralDriver?->ref_by_earning_amount), locale: $referralUser?->current_language_key),
                        status: $push['status'],
                        ride_request_id: $referralUser?->id,
                        notification_type: 'referral_code',
                        action: $push['action'],
                        user_id: $referralUser?->id
                    );
                }
                if ($referralDriver?->driver_earning_amount > 0) {
                    $this->driverReferralEarningTransaction($user, $referralDriver?->driver_earning_amount);
                    if ($request->fcm_token) {
                        $push = getNotification('referral_reward_received');
                        sendDeviceNotification(fcm_token: $request->fcm_token,
                            title: translate(key: $push['title'], locale: $user?-> current_language_key),
                            description:  textVariableDataFormat(value: $push['description'], referralRewardAmount: getCurrencyFormat($referralDriver?->ref_by_earning_amount), locale: $user?->current_language_key),
                            status: $push['status'],
                            ride_request_id: $user?->id,
                            notification_type: 'referral_code',
                            action: $push['action'],
                            user_id: $user?->id
                        );
                    }
                }
            }
        }

        /**
         * phone no verification SMS_Body
         */
        $this->authService->sendOtpToClient($user);
        return response()->json(responseFormatter(REGISTRATION_200));
    }


    public function login(AuthApiRequest $request): JsonResponse
    {
        $user = $this->authService->checkClientRoute($request);
        if (!$user) {
            return response()->json(responseFormatter(constant: AUTH_LOGIN_404), 403);
        }
        foreach ($user->tokens as $token) {
            $token->revoke();
        }

        $hit_limit = businessConfig('maximum_login_hit')?->value ?? 5;
        $block_time = businessConfig('temporary_login_block_time')?->value ?? 60;

        $seconds_passed = Carbon::parse($user->blocked_at)->diffInSeconds();
        if ($user->is_temp_blocked) {
            if (isset($user->blocked_at) && Carbon::parse($user->blocked_at)->DiffInSeconds() <= $block_time) {
                $time = $block_time - Carbon::parse($user->blocked_at)->DiffInSeconds();
                return response()->json([
                    "response_code" => "too_many_attempt_405",
                    "message" => translate('please_try_again_after_') . CarbonInterval::seconds($time)->cascade()->forHumans(),
                ], 403);
            }

            $user->failed_attempt = 0;
            $user->is_temp_blocked = 0;
            $user->blocked_at = null;
            $user->save();
        }

        if (!Hash::check($request['password'], $user['password'])) {
            $user->failed_attempt += 1;
            if ($user->failed_attempt >= (int)$hit_limit) {
                $user->is_temp_blocked = 1;
                $user->blocked_at = now();
            }
            $user->save();
            return response()->json(responseFormatter(AUTH_LOGIN_401), 403);
        }

        if (Hash::check($request['password'], $user['password'])) {
            if ($user->is_active) {
                $verification = $user->user_type == CUSTOMER ? (businessConfig('customer_verification')?->value ?? 0) : (businessConfig('driver_verification')?->value ?? 0);

                if ($verification && !$user->phone_verified_at) {

                    if (businessConfig('firebase_otp_verification_status')?->value != 1) {
                        /**
                         * Phone verification SMS_Body
                         */
                        $this->authService->sendOtpToClient($user);
                    }
                  //  return response()->json([$user,$verification,CUSTOMER,$user->phone_verified_at]); // 12-05-2026 Y2R
                    return response()->json(responseFormatter(constant: DEFAULT_SENT_OTP_200, content: [
                        'is_phone_verified' => is_null($user->phone_verified_at) ? 0 : 1,
                        'verification_url' => $user->user_type == CUSTOMER ? '/api/customer/auth/otp-login' : '/api/driver/auth/otp-login'
                    ]), 202);
                }
                $access_type = $user->user_type == CUSTOMER ? CUSTOMER_PANEL_ACCESS : DRIVER_PANEL_ACCESS;
                $userData = [
                    'failed_attempt' => 0,
                    'is_temp_blocked' => 0,
                    'blocked_at' => null,
                ];
                $user = $this->authService->update(id: $user->id, data: $userData);
                return response()->json(responseFormatter(AUTH_LOGIN_200, $this->authenticate($user, $access_type)));
            }
            if ($user->user_type === 'driver') {
                return response()->json(responseFormatter(DEFAULT_USER_UNDER_REVIEW_DISABLED_401), 403);
            }
            return response()->json(responseFormatter(DEFAULT_USER_DISABLED_401), 403);
        }

        return response()->json(responseFormatter(AUTH_LOGIN_401), 403);
    }

    public function getCategorieDrivers(Request $request): JsonResponse
    {
        $rows = DB::table('categorie_driver')
            ->select('id','lib_categ_driver','flag_categ_driver','code_categ_driver','created_at','updated_at')
            ->get();
        return response()->json($rows, 200);
    }

    public function logout(): JsonResponse
    {
        if (Auth::user() !== null) {
            Auth::user()->token()->revoke();
            Auth::user()->fcm_token = null;
            Auth::user()->save();
        }
        return response()->json(responseFormatter(AUTH_LOGOUT_200), 200);
    }

    public function updateFcmToken(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'fcm_token' => 'required',
        ]);
        if ($validator->fails()) {

            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 403);
        }
        $user = $this->driverService->findOne(auth('api')->id());
        if (auth('api')->user() !== null) {
            auth()->user()->fcm_token = $request->fcm_token;
            auth()->user()->save();
        }
        return response()->json(responseFormatter(DEFAULT_UPDATE_200), 200);
    }

    public function delete(): JsonResponse
    {
        $user = $this->driverService->findOne(auth('api')->id());

        if ($user->user_type == DRIVER) {
            if (count($user->getDriverLastTrip()) != 0 || $user?->userAccount->payable_balance > 0 || $user?->userAccount->pending_balance > 0 || $user?->userAccount->receivable_balance > 0) {
                return response()->json(responseFormatter(
                    constant: AUTH_LOGIN_403,
                    errors: [['error_code' => 403, 'message' => translate("Sorry! you can't delete your account, because your ride is ongoing or your payment is due.")]]), 403);
            }
        }
        if ($user->user_type == CUSTOMER) {
            if (count($user->getCustomerUnpaidParcelAndTrips()) > 0 || count($user->getCustomerPendingTrips()) > 0 || count($user->getCustomerAcceptedTrips()) > 0 || count($user->getCustomerOngingTrips()) > 0 || count($user->getCustomerOutForPickupTrips()) > 0) {
                return response()->json(responseFormatter(
                    constant: AUTH_LOGIN_403,
                    errors: [['error_code' => '403', 'message' => translate("Sorry! you can't delete your account, because your ride is ongoing or payment due.")]]), 403);
            }

        }


        if (auth('api')->user() !== null) {
            auth('api')->user()->token()->revoke();
            auth()->user()->fcm_token = null;
            auth()->user()->deleted_at = now();
            auth()->user()->save();
        }
        return response()->json(responseFormatter(ACCOUNT_DELETED_200), 200);
    }

 public function sendOtp(Request $request)
    {
      //  return response()->json('je suis rentrer ici',403);
        $validator = Validator::make($request->all(), [
                        'phone_or_email' => 'required',
                        'fcm_token' => 'nullable|string'
        ]);

        if ($validator->fails()) {
            return response()->json(responseFormatter(constant: AUTH_LOGIN_403, errors: errorProcessor($validator)), 403);
        }

        $resend_after = businessConfig('otp_resend_time')?->value ?? 60;

       // $this->otpVerificationService->create();

        $data = $this->otpVerificationService->findOneBy(criteria: ['phone_or_email' => $request->phone_or_email]);

        if ($data && Carbon::parse($data->updated_at)->diffInSeconds() < $resend_after) {

            return response()->json([
                'response_code' => 'too_many_attempt_405',
                'message' => translate('please_try_again_after_') . CarbonInterval::seconds($resend_after - Carbon::parse($data->updated_at)->diffInSeconds())->forHumans(),
            ], 403);
        }
        if ($data) {
           // return response()->json( 'je suis ',400);
            $this->otpVerificationService->delete(id: $data->id);
        }

      //  return response()->json( $data,200);
        // Déterminer si l'utilisateur existe pour le type demandé par la route (customer/driver).
        $route = str_contains($request->route()->getPrefix(), 'customer');
        $existingUser = $this->authService->checkClientRoute($request);
        $isNewUser = $existingUser ? false : true;
        $requestedType = $route ? CUSTOMER : DRIVER;
        $phoneExistsAnyType = User::query()->where('phone', $request->phone_or_email)->exists();

        if ($existingUser && $request->filled('fcm_token')) {
            $this->authService->updateLoginUser(id: $existingUser->id, data: ['fcm_token' => $request->fcm_token]);
        }

        // Génère et enregistre l'OTP pour le numéro (ne crée pas d'utilisateur)
        $otpResult = $this->authService->sendOtpToClient(
            $existingUser ?: $request->phone_or_email,
            null,
            $request->fcm_token
        );

        $generatedOtp = is_array($otpResult) ? ($otpResult['otp'] ?? null) : $otpResult;
        $pushSent = is_array($otpResult) ? (bool)($otpResult['push_sent'] ?? false) : false;
        $deliveryChannel = is_array($otpResult) ? ($otpResult['delivery_channel'] ?? 'sms') : 'sms';

        return response()->json(responseFormatter(DEFAULT_200, [
            'otp' => env('APP_MODE') == 'live' ? null : $generatedOtp,
            'push_sent' => $pushSent,
            'delivery_channel' => $deliveryChannel,
            'is_new_user' => $isNewUser,
            'auth_flow_action' => $isNewUser ? 'register' : 'login',
            'requested_user_type' => $requestedType,
            'phone_exists_with_other_type' => $isNewUser && $phoneExistsAnyType
        ]));
    }


//    public function sendOtp(Request $request)
//    {
//        $validator = Validator::make($request->all(), [
//            'phone_or_email' => 'required'
//        ]);
//
//        if ($validator->fails()) {
//            return response()->json([
//                'response_code' => 'validation_error',
//                'message' => $validator->errors()->first()
//            ], 400);
//        }
//
//        $phone = $request->phone_or_email;
//
//        // Nettoyer et valider le numéro
//        $phone = $this->cleanPhoneNumber($phone);
//
//        if (!$this->isValidPhoneNumber($phone)) {
//            return response()->json([
//                'response_code' => 'invalid_phone',
//                'message' => 'Numéro de téléphone invalide'
//            ], 400);
//        }
//
//        // Anti-spam avec gestion améliorée
//        $resendAfter = businessConfig('otp_resend_time')?->value ?? 60;
//
//        $lastOtp = $this->otpVerificationService->findOneBy([
//            'phone_or_email' => $phone
//        ]);
//
//        if ($lastOtp) {
//            $secondsSinceLast = Carbon::parse($lastOtp->updated_at)->diffInSeconds();
//
//            if ($secondsSinceLast < $resendAfter) {
//                $waitTime = $resendAfter - $secondsSinceLast;
//
//                return response()->json([
//                    'response_code' => 'too_many_attempts',
//                    'message' => 'Veuillez réessayer après ' . $waitTime . ' secondes',
//                    'retry_after' => $waitTime
//                ], 429);
//            }
//
//            // Supprimer l'ancien OTP
//            $this->otpVerificationService->delete(id: $lastOtp->id);
//        }
//
//        // Générer OTP
//        $otp = env('APP_MODE') == 'live' ? rand(100000, 999999) : '000000';
//
//        // Enregistrer
//        $otpData = [
//            'phone_or_email' => $phone,
//            'otp' => $otp,
//            'expires_at' => Carbon::now()->addMinutes(10),
//            'failed_attempt' => 0,
//            'is_used' => false,
//            'is_temp_blocked' => false,
//            'created_at' => now(),
//            'updated_at' => now()
//        ];
//
//        $otpRecord = $this->otpVerificationService->create($otpData);
//
//        // Envoyer SMS (en production)
//        if (env('APP_MODE') == 'live') {
//            try {
//                $smsSent = $this->sendSms($phone, "Votre code de vérification est: $otp");
//
//                if (!$smsSent) {
//                    // Log l'erreur mais ne pas échouer si possible
//                    Log::error("Échec d'envoi SMS à: $phone");
//                }
//            } catch (\Exception $e) {
//                Log::error("Erreur SMS: " . $e->getMessage());
//            }
//        }
//
//        // Retourner la réponse
//        return response()->json([
//            'response_code' => 'success',
//            'message' => 'OTP envoyé avec succès',
//            'data' => [
//                'phone' => $phone,
//                'otp' => env('APP_MODE') == 'live' ? null : $otp, // Cacher en prod
//                'otp_id' => $otpRecord->id,
//                'resend_after' => $resendAfter
//            ]
//        ]);
//    }

// c'est le dernier

//    public function sendOtp(Request $request)
//    {
//        $validator = Validator::make($request->all(), [
//            'phone_or_email' => 'required'
//        ]);
//
//        if ($validator->fails()) {
//            return response()->json([
//                'response_code' => 'validation_error',
//                'message' => $validator->errors()->first()
//            ], 400);
//        }
//
//        $phone = $request->phone_or_email;
//
//        // Nettoyer le numéro
//        $phone = preg_replace('/[^0-9+]/', '', $phone);
//
//        // S'assurer qu'il commence par +
//        if (substr($phone, 0, 1) !== '+') {
//            $phone = '+' . $phone;
//        }
//
//        // Validation basique
//        if (!preg_match('/^\+[0-9]{9,15}$/', $phone)) {
//            return response()->json([
//                'response_code' => 'invalid_phone',
//                'message' => 'Numéro de téléphone invalide'
//            ], 400);
//        }
//
//        // Contrôle anti-spam
//        $resend_after = businessConfig('otp_resend_time')?->value ?? 60;
//        $lastOtp = $this->otpVerificationService->findOneBy([
//            'phone_or_email' => $phone
//        ]);
//
//        if ($lastOtp) {
//            $secondsSinceLast = Carbon::parse($lastOtp->updated_at)->diffInSeconds();
//
//            if ($secondsSinceLast < $resend_after) {
//                $waitTime = $resend_after - $secondsSinceLast;
//
//                return response()->json([
//                    'response_code' => 'too_many_attempts',
//                    'message' => 'Veuillez réessayer après ' . $waitTime . ' secondes'
//                ], 429);
//            }
//
//            // Supprimer l'ancien OTP
//            $this->otpVerificationService->delete(id: $lastOtp->id);
//        }
//
//        // Générer OTP
//        $otp = env('APP_MODE') == 'live' ? rand(100000, 999999) : '000000';
//
//        // ENREGISTRER L'OTP DANS LA BD D'ABORD
//        $otpData = [
//            'phone_or_email' => $phone,
//            'otp' => $otp,
//            'expires_at' => Carbon::now()->addMinutes(10),
//            'failed_attempt' => 0,
//            'is_used' => false,
//            'is_temp_blocked' => false,
//            'created_at' => now(),
//            'updated_at' => now()
//        ];
//
//        $otpRecord = $this->otpVerificationService->create($otpData);
//
//        // ENVOYER LE SMS (mais continuer même en cas d'échec)
//        $smsSent = false;
//        $smsMessage = "Votre code de vérification est: $otp";
//
//        if (env('APP_MODE') == 'live') {
//            try {
//                $smsSent = $this->sendSms($phone, $smsMessage);
//
//                if (!$smsSent) {
//                    // Loguer l'erreur mais CONTINUER
//                    Log::error("Échec d'envoi SMS à: $phone");
//
//                    // En mode développement/test, on peut quand même continuer
//                    if (env('APP_ENV') != 'production') {
//                        $smsSent = true; // Forcer pour les tests
//                    }
//                }
//            } catch (\Exception $e) {
//                Log::error("Erreur SMS: " . $e->getMessage());
//                // Continuer malgré l'erreur
//            }
//        } else {
//            // En mode développement, simuler l'envoi
//            $smsSent = true;
//            Log::info("OTP généré pour $phone: $otp (DEV MODE)");
//        }
//
//        // Retourner la réponse TOUJOURS, même si SMS échoue
//        return response()->json([
//            'response_code' => $smsSent ? 'success' : 'sms_failed_but_otp_saved',
//            'message' => $smsSent ? 'OTP envoyé avec succès' : 'OTP généré mais SMS non envoyé',
//            'data' => [
//                'phone' => $phone,
//                'otp' => env('APP_MODE') == 'live' ? null : $otp, // Cacher en production
//                'otp_id' => $otpRecord->id,
//                'expires_at' => $otpRecord->expires_at,
//                'sms_sent' => $smsSent
//            ]
//        ], $smsSent ? 200 : 206); // 206 = Partial Content
//    }

    private function cleanPhoneNumber($phone)
    {
        // Supprimer les espaces et caractères spéciaux
        $phone = preg_replace('/[^0-9+]/', '', $phone);

        // Ajouter l'indicatif si manquant
        if (substr($phone, 0, 1) !== '+') {
            // Ajoutez votre logique d'indicatif par défaut
            $phone = '+225' . $phone; // Exemple pour Côte d'Ivoire
        }

        return $phone;
    }

    private function isValidPhoneNumber($phone)
    {
        // Validation E.164 standard
        return preg_match('/^\+[1-9]\d{1,14}$/', $phone);
    }



//    public function sendOtp(Request $request)
//    {
//        $validator = Validator::make($request->all(), [
//            'phone_or_email' => 'required'
//        ]);
//
//        if ($validator->fails()) {
//            return response()->json([
//                'response_code' => 'validation_error',
//                'message' => 'Numéro de téléphone requis'
//            ], 400);
//        }
//
//        $phone = $request->phone_or_email;
//
//        // Vérifier le format du numéro
//        if (!preg_match('/^\+?[0-9]{9,15}$/', $phone)) {
//            return response()->json([
//                'response_code' => 'invalid_phone',
//                'message' => 'Numéro de téléphone invalide'
//            ], 400);
//        }
//
//        // Contrôle anti-spam
//        $resend_after = businessConfig('otp_resend_time')?->value ?? 60;
//        $lastOtp = $this->otpVerificationService->findOneBy([
//            'phone_or_email' => $phone
//        ]);
//
//        if ($lastOtp && Carbon::parse($lastOtp->updated_at)->diffInSeconds() < $resend_after) {
//            $waitTime = $resend_after - Carbon::parse($lastOtp->updated_at)->diffInSeconds();
//
//            return response()->json([
//                'response_code' => 'too_many_attempts',
//                'message' => 'Veuillez réessayer après ' . $waitTime . ' secondes'
//            ], 429);
//        }
//
//        // Supprimer les anciens OTP
//        if ($lastOtp) {
//            $this->otpVerificationService->delete(id: $lastOtp->id);
//        }
//
//        // Générer OTP (000000 en dev, aléatoire en prod)
//        $otp = env('APP_MODE') == 'live' ? rand(100000, 999999) : '000000';
//
//        // Enregistrer l'OTP
//        $otpData = [
//            'phone_or_email' => $phone,
//            'otp' => $otp,
//            'expires_at' => Carbon::now()->addMinutes(10),
//            'created_at' => now(),
//            'updated_at' => now()
//        ];
//
//        $this->otpVerificationService->create($otpData);
//
//        // ENVOYER LE SMS (simulé en dev)
//        if (env('APP_MODE') == 'live') {
//            $smsSent = $this->sendSms($phone, "Votre code de vérification est: $otp");
//
//            if (!$smsSent) {
//                return response()->json([
//                    'response_code' => 'sms_failed',
//                    'message' => 'Échec d\'envoi du SMS'
//                ], 500);
//            }
//        }
//
//        // Retourner la réponse
//        return response()->json([
//            'response_code' => 'success',
//            'message' => 'OTP envoyé avec succès',
//            'data' => [
//                'phone' => $phone,
//                'otp' => env('APP_MODE') == 'live' ? $otp : $otp, // Cacher en production
//                'is_new_user' => true // Toujours true pour le premier envoi
//            ]
//        ]);
//    }
    public function otpVerification(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'phone_or_email' => 'required',
            'otp' => 'required|min:6|max:6'
        ]);



        if ($validator->fails()) {
            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 403);
        }

        // Do NOT create a user here. We only look up an existing user for the requested panel.
        $isCustomerRoute = str_contains($request->route()->getPrefix(), 'customer');
        $requestedType = $isCustomerRoute ? CUSTOMER : DRIVER;
        $existingUser = $this->authService->checkClientRoute($request);
        $phoneExistsAnyType = User::query()->where('phone', $request['phone_or_email'])->exists();
        $otp = $this->otpVerificationService->findOneBy(criteria: ['phone_or_email' => $request['phone_or_email']]);

        if (!$otp) {
            return response()->json(responseFormatter(DEFAULT_404), 403);
        }

        $block_time = businessConfig('temporary_block_time')?->value ?? 30;

        $seconds_passed = $otp->blocked_at ? Carbon::parse($otp->blocked_at)->diffInSeconds() : null;

        if ($otp->is_temp_blocked && $seconds_passed !== null && $seconds_passed < $block_time) {
            return response()->json([
                'response_code' => 'too_many_attempt_405',
                'message' => translate('please_try_again_after_') . CarbonInterval::seconds($block_time - $seconds_passed)->forHumans()
            ], 403);
        }

        if ($otp->is_temp_blocked) {
            // Reset block if block duration passed or blocked_at is null
            $otpData = [
                'is_temp_blocked' => false,
                'blocked_at' => null,
                'failed_attempt' => 0,
            ];
            $this->otpVerificationService->update(id: $otp->id, data: $otpData);
            // refresh local object
            $otp = $this->otpVerificationService->findOneBy(criteria: ['id' => $otp->id]);
        }
        if (Carbon::parse($otp->expires_at) > now() && ((int)$otp->otp) === ((int)$request['otp'])) {
            // Delete OTP record regardless
            $this->otpVerificationService->delete(id: $otp->id);
            // If a user exists, mark phone verified and authenticate
            if ($existingUser) {
                if (!$existingUser->phone_verified_at) {
                    $userData = ['phone_verified_at' => now()];
                    $this->authService->updateLoginUser(id: $existingUser->id, data: $userData);
                }
                $authenticatedData = self::authenticate(
                    $existingUser,
                    $existingUser->user_type == CUSTOMER ? CUSTOMER_PANEL_ACCESS : DRIVER_PANEL_ACCESS
                );

                if (is_array($authenticatedData) && isset($authenticatedData['data']) && is_array($authenticatedData['data'])) {
                    $authenticatedData['data']['firebase_custom_token'] = $this->createFirebaseCustomTokenForUser($existingUser);
                }

                return response()->json(responseFormatter(AUTH_LOGIN_200, $authenticatedData));
            }
            // User doesn't exist for requested panel: tell app to open registration.
            return response()->json(responseFormatter(DEFAULT_200, [
                'is_new_user' => true,
                'auth_flow_action' => 'register',
                'requested_user_type' => $requestedType,
                'phone_exists_with_other_type' => $phoneExistsAnyType,
            ]));
        }
      //  return response()->json([$otp->is_temp_blocked], 403);
        $hit_limit = businessConfig('maximum_otp_hit')?->value ?? 5;
        $otp->increment('failed_attempt');
        // reload to get updated failed_attempt
        $otp = $this->otpVerificationService->findOneBy(criteria: ['id' => $otp->id]);
        if ($otp->failed_attempt >= $hit_limit) {
            $otpData = [
                'is_temp_blocked' => true,
                'blocked_at' => now(),
                'failed_attempt' => $otp->failed_attempt,
            ];
            $this->otpVerificationService->update(id: $otp->id, data: $otpData);
        }
        return response()->json(responseFormatter(OTP_MISMATCH_404), 403);
    }

  /*  public function otpVerification(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'phone_or_email' => 'required',
            'otp' => 'required|digits:6'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'response_code' => 'validation_error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 400);
        }

        $phone = $request->phone_or_email;
        $otpCode = $request->otp;

        // 1. Vérifier l'OTP dans la table otp_verifications
        $otpRecord = $this->otpVerificationService->findOneBy([
            'phone_or_email' => $phone,
            'otp' => $otpCode,
            ['expires_at', '>', Carbon::now()],
            ['is_used', '=', false]
        ]);

        if (!$otpRecord) {
            // Gérer les tentatives échouées
            $failedOtp = $this->otpVerificationService->findOneBy([
                'phone_or_email' => $phone
            ]);

            if ($failedOtp) {
                $failedOtp->increment('failed_attempt');

                $maxAttempts = businessConfig('maximum_otp_hit')?->value ?? 5;
                if ($failedOtp->failed_attempt >= $maxAttempts) {
                    $this->otpVerificationService->update(
                        id: $failedOtp->id,
                        data: [
                            'is_temp_blocked' => true,
                            'blocked_at' => now()
                        ]
                    );

                    $blockTime = businessConfig('temporary_block_time')?->value ?? 30;
                    return response()->json([
                        'response_code' => 'account_temporarily_blocked',
                        'message' => 'Trop de tentatives échouées. Compte temporairement bloqué.'
                    ], 429);
                }
            }

            return response()->json([
                'response_code' => 'invalid_otp',
                'message' => 'Code OTP invalide ou expiré'
            ], 401);
        }

        // 2. Vérifier si l'utilisateur existe dans la base
        // Chercher d'abord comme customer, puis comme driver
        $user = $this->userRepository->findOneBy([
            'phone' => $phone,
            'user_type' => CUSTOMER
        ]);

        if (!$user) {
            $user = $this->userRepository->findOneBy([
                'phone' => $phone,
                'user_type' => DRIVER
            ]);
        }

        // 3. Marquer l'OTP comme utilisé
        $this->otpVerificationService->update(
            id: $otpRecord->id,
            data: [
                'is_used' => true,
                'used_at' => now()
            ]
        );

        // 4. Préparer la réponse
        $response = [
            'response_code' => 'otp_verified',
            'message' => 'OTP vérifié avec succès',
            'data' => [
                'phone' => $phone,
                'user_exists' => $user ? true : false,
                'otp_verification_id' => $otpRecord->id // Important pour l'inscription
            ]
        ];

        // 5. Si l'utilisateur existe, le connecter
        if ($user) {
            // Mettre à jour phone_verified_at si ce n'est pas déjà fait
            if (!$user->phone_verified_at) {
                $this->userRepository->update(
                    id: $user->id,
                    data: ['phone_verified_at' => now()]
                );
            }

            // Générer le token
            $token = $user->createToken('auth_token')->plainTextToken;

            $response['data']['token'] = $token;
            $response['data']['user'] = [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
                'user_type' => $user->user_type,
                'is_active' => $user->is_active
            ];

            // Déterminer le panel d'accès
            $access = $user->user_type == CUSTOMER ? CUSTOMER_PANEL_ACCESS : DRIVER_PANEL_ACCESS;
            $response['data']['access'] = $access;
        }

        return response()->json($response);
    }*/

    public function firebaseOtpVerification(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'session_info' => 'required',
            'phone_or_email' => 'required',
            'code' => 'required',
        ]);

        if ($validator->fails()) {

            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 403);
        }

        $isCustomerRoute = str_contains($request->route()->getPrefix(), 'customer');
        $requestedType = $isCustomerRoute ? CUSTOMER : DRIVER;
        $user = $this->authService->checkClientRoute($request);
        $phoneExistsAnyType = User::query()->where('phone', $request['phone_or_email'])->exists();
        $webApiKey = businessConfig('firebase_otp_web_api_key')?->value ?? '';
        $response = Http::post('https://identitytoolkit.googleapis.com/v1/accounts:signInWithPhoneNumber?key=' . $webApiKey, [
            'sessionInfo' => $request->session_info,
            'phoneNumber' => $request->phone_or_email,
            'code' => $request->code,
        ]);

        $responseData = $response->json();

        if (isset($responseData['error'])) {
            return response()->json(responseFormatter(OTP_MISMATCH_404), 403);
//
//            $errors = [];
//            $errors[] = ['code' => "403", 'message' => $responseData['error']['message']];
//            return response()->json(['errors' => $errors], 403);
        }


        if (!$user) {
            return response()->json(responseFormatter(DEFAULT_200, [
                'is_new_user' => true,
                'auth_flow_action' => 'register',
                'requested_user_type' => $requestedType,
                'phone_exists_with_other_type' => $phoneExistsAnyType,
            ]));
        }

        if (!$user->phone_verified_at) {
            $userData = [
                'phone_verified_at' => now()
            ];
            $this->authService->updateLoginUser(id: $user->id, data: $userData);
        }
        return response()->json(responseFormatter(AUTH_LOGIN_200, self::authenticate($user, $user->user_type == CUSTOMER ? CUSTOMER_PANEL_ACCESS : DRIVER_PANEL_ACCESS)));

    }


    public function customerSocialLogin(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'token' => 'required',
            'unique_id' => 'required',
            'email' => 'required',
            'medium' => 'required|in:google,facebook',
        ]);

        if ($validator->fails()) {
            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 403);
        }

        $client = new Client();
        $token = $request['token'];
        $email = $request['email'];
        $unique_id = $request['unique_id'];

        try {
            if ($request['medium'] == 'google') {
                $res = $client->request('GET', 'https://www.googleapis.com/oauth2/v3/tokeninfo?id_token=' . $token);
            } elseif ($request['medium'] == 'facebook') {
                $res = $client->request('GET', 'https://graph.facebook.com/' . $unique_id . '?access_token=' . $token . '&&fields=name,email');
            }
            $data = json_decode($res->getBody()->getContents(), true);

        } catch (Exception $exception) {
            return response()->json(responseFormatter(DEFAULT_401), 403);
        }

        if (strcmp($email, $data['email']) === 0) {
            $user = $this->customer->getBy(column: 'email', value: $request['email']);
            if (!$user) {
                $name = explode(' ', $data['name']);
                $attributes = [
                    'first_name' => $name[0],
                    'last_name' => end($name),
                    'email' => $data['email'],
                    'profile_image' => 'def.png',
                    'password' => bcrypt(rand(1000000, 9999999))
                ];
                $user = $this->customer->store($attributes);
            }
            return response()->json(responseFormatter(AUTH_LOGIN_200, self::authenticate($user, CUSTOMER_PANEL_ACCESS)), 200);
        }

        return response()->json(responseFormatter(DEFAULT_404), 401);
    }

    public function otpLogin(Request $request): JsonResponse
    {

        $validator = Validator::make($request->all(), [
            'phone_or_email' => 'required|min:8|max:20'
        ]);
        if ($validator->fails()) {

            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 403);
        }
        $user = $this->authService->checkClientRoute($request);

        if (!$user) {
            return response()->json(responseFormatter(USER_NOT_FOUND_404), 403);
        }

        $verification = businessConfig('customer_verification', BUSINESS_INFORMATION)->value ?? 0;
        if (!$verification) {

            return response()->json(responseFormatter(CUSTOMER_VERIFICATION_400), 403);
        }
        /**
         * otp login SMS_Body
         */
        $this->authService->sendOtpToClient($user);

        return response()->json(responseFormatter(DEFAULT_200));

    }


    public function resetPassword(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'phone_or_email' => 'required|min:8|max:20',
            'password' => 'required|min:8',
        ]);

        if ($validator->fails()) {

            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 403);
        }
        $user = $this->authService->checkClientRoute($request);

        if (!$user) {
            return response()->json(responseFormatter(constant: USER_404), 403);
        }
        $attributes = [
            'password' => bcrypt($request['password'])
        ];

        $this->authService->updateLoginUser(id: $user->id, data: $attributes);

        return response()->json(responseFormatter(constant: DEFAULT_PASSWORD_RESET_200, errors: errorProcessor($validator)), 200);

    }


    public function forgetPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phone_or_email' => 'required|min:8|max:20',
        ]);

        if ($validator->fails()) {

            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 403);
        }
        $user = $this->authService->checkClientRoute($request);
        if (!$user) {
            return response()->json(responseFormatter(USER_NOT_FOUND_404), 403);
        }
        /**
         * forget password SMS_Body
         */
        $this->authService->sendOtpToClient($user);

        return response()->json(responseFormatter(DEFAULT_200));
    }


    /**
     * @param Request $request
     * @return JsonResponse
     */

    public function changePassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'password' => 'required',
            'new_password' => 'required|min:8|different:password',
        ]);
        if ($validator->fails()) {

            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 403);
        }
        $user = $request->user('api');
        if (Hash::check($request->password, $user->password)) {
            $attributes = [
                'password' => bcrypt($request['new_password'])
            ];
            $this->authService->updateLoginUser(id: $user->id, data: $attributes);
            //Mart profile update
            if (checkSelfExternalConfiguration()) {
                $martBaseUrl = externalConfig('mart_base_url')?->value;
                $systemSelfToken = externalConfig('system_self_token')?->value;
                $martToken = externalConfig('mart_token')?->value;
                try {
                    $response = Http::asForm()->post($martBaseUrl . '/api/v1/customer/external-update-data',
                        [
                            'bearer_token' => $request->bearerToken(),
                            'token' => $martToken,
                            'external_base_url' => url('/'),
                            'external_token' => $systemSelfToken,
                        ]);
                } catch (\Exception $exception) {

                }
            }
            return response()->json(responseFormatter(constant: DEFAULT_PASSWORD_CHANGE_200));
        }
        return response()->json(responseFormatter(constant: DEFAULT_PASSWORD_MISMATCH_403), 403);
    }

    public function userExistOrNotChecking(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'phone_or_email' => 'required',
        ]);
        if ($validator->fails()) {
            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 403);
        }

        $user = $this->authService->checkClientRoute($request);
        if (!$user) {
            $isCustomerRoute = str_contains($request->route()->getPrefix(), 'customer');
            $requestedType = $isCustomerRoute ? CUSTOMER : DRIVER;
            $phoneExistsAnyType = User::query()->where('phone', $request->phone_or_email)->exists();

            return response()->json(responseFormatter(DEFAULT_200, [
                'exists_for_requested_type' => false,
                'is_new_user' => true,
                'auth_flow_action' => 'register',
                'requested_user_type' => $requestedType,
                'phone_exists_with_other_type' => $phoneExistsAnyType,
            ]));
        }
        return response()->json(responseFormatter(DEFAULT_200, [
            'exists_for_requested_type' => true,
            'is_new_user' => false,
            'auth_flow_action' => 'login',
            'requested_user_type' => $user->user_type,
            'user' => $user,
        ]));
    }

    private function authenticate($user, $access_type)
    {
        return [
            'token' => $user->createToken($access_type)->accessToken,
            'is_active' => $user->is_active,
            'is_phone_verified' => is_null($user['phone_verified_at']) ? 0 : 1,
            'is_profile_verified' => $user->isProfileVerified(),
        ];
    }


    public function customerRegistrationFromMart(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'first_name' => 'required',
            'last_name' => 'required',
            'email' => 'email|unique:users',
            'phone' => 'required|regex:/^([0-9\s\-\+\(\)]*)$/|min:8|max:17',
            'password' => 'required|min:8',
        ]);
        if ($validator->fails()) {
            $data = [
                'status' => false,
                'errors' => errorProcessor($validator),
            ];
            return response()->json(data: $data);
        }
        try {
            $customer = $this->customerService->create($request->all());
            $data = [
                'status' => true,
                'data' => $customer
            ];
            return response()->json(data: $data);
        } catch (\Exception $exception) {
            $data = [
                'status' => false,
                'errors' => ['error_code' => $exception->getCode(), 'message' => translate($exception->getMessage())],
            ];
            return response()->json(data: $data);
        }
    }

    public function customerLoginFromMart(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phone_or_email' => 'required',
            'token' => 'required',
        ]);
        if ($validator->fails()) {
            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($validator)), 403);
        }
        $customer = $this->customerService->findOneBy(criteria: ['phone' => $request->phone_or_email, 'user_type' => CUSTOMER]);
        if (checkSelfExternalConfiguration()) {
            $martBaseUrl = externalConfig('mart_base_url')?->value;
            $systemSelfToken = externalConfig('system_self_token')?->value;
            $martToken = externalConfig('mart_token')?->value;
            if (!$customer) {
                try {
                    $response = Http::withToken($request->token)->post($martBaseUrl . '/api/v1/customer/get-data',
                        [
                            'token' => $martToken,
                            'external_base_url' => url('/'),
                            'external_token' => $systemSelfToken,
                        ]);

                    if ($response->successful()) {
                        $martCustomerResponse = $response->json();
                        if ($martCustomerResponse['status']) {
                            $martCustomer = $martCustomerResponse['data'];
                            $customerData = [
                                'first_name' => $martCustomer['f_name'],
                                'last_name' => $martCustomer['l_name'],
                                'email' => $martCustomer['email'],
                                'phone' => $martCustomer['phone'],
                                'password' => $martCustomer['password'],
                                'phone_verified_at' => $martCustomer['is_phone_verified'] == 1 ? now() : null,
                            ];
                            $customer = $this->customerService->findOneBy(criteria: ['email' => $customerData['email']]);
                            if ($customer) {
                                return response()->json(responseFormatter([
                                    'response_code' => 'email_unique_402',
                                    'message' => 'Email already exists, Please update mart email and switch drivemond',
                                ]), 403);
                            }
                            $customer = $this->customerService->createExternalCustomer($customerData);
                        } else {
                            $martCustomer = $martCustomerResponse['data'];
                            if ($martCustomer['error_code'] == 402) {
                                return response()->json(responseFormatter([
                                    'response_code' => 'mart_external_configuration_402',
                                    'message' => 'Mart external authentication failed',
                                ]), 403);
                            }
                        }

                    } else {
                        return response()->json(responseFormatter([
                            'response_code' => 'mart_user_404',
                            'message' => 'Mart user not found',
                        ]), 403);
                    }
                } catch (\Exception $exception) {

                }

            }

            if (Auth::loginUsingId($customer->id) && $customer->is_active) {
                $customerData = [
                    'failed_attempt' => 0,
                    'is_temp_blocked' => 0,
                    'blocked_at' => null,
                ];
                $customer = $this->authService->update(id: $customer->id, data: $customerData);
                return response()->json(responseFormatter(AUTH_LOGIN_200, $this->authenticate($customer, CUSTOMER_PANEL_ACCESS)));
            }

            return response()->json(responseFormatter(AUTH_LOGIN_401), 403);
        }
        return response()->json(responseFormatter([
            'response_code' => 'external_config_404',
            'message' => 'External configuration not found',
        ]), 403);
    }


}
