<?php

namespace Modules\AuthManagement\Service;

use App\Service\BaseService;
use Carbon\Carbon;

use Illuminate\Database\Eloquent\Model;
use Modules\BusinessManagement\Repository\SettingRepositoryInterface;
use Modules\Gateways\Library\InfobipService;
use Modules\Gateways\Traits\SmsGateway;
use Modules\UserManagement\Repository\OtpVerificationRepositoryInterface;
use Modules\UserManagement\Repository\UserRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Nette\Utils\Random;
class AuthService extends BaseService implements Interfaces\AuthServiceInterface
{
    use SmsGateway;

    protected $userRepository;
    protected $otpVerificationRepository;
    protected $settingRepository;

    public function __construct(UserRepositoryInterface $userRepository, OtpVerificationRepositoryInterface $otpVerificationRepository, SettingRepositoryInterface $settingRepository)
    {
        parent::__construct($userRepository);
        $this->userRepository = $userRepository;
        $this->otpVerificationRepository = $otpVerificationRepository;
        $this->settingRepository = $settingRepository;
    }

    public function checkClientRoute($request)
    {
        $route = str_contains($request->route()?->getPrefix(), 'customer');
        if ($route) {
            $user = $this->userRepository->findOneBy(criteria: ['phone' => $request->phone_or_email, 'user_type' => CUSTOMER]);
            if($user==null){
                $userData = [
                    'phone' => $request->phone_or_email,
                    'loyalty_points' => 0,
                    'user_type' => 'customer',
                    'current_language_key' => 'fr',
                    'failed_attempt' => 0,
                    'is_temp_blocked' => 0,
                    'is_active' => 1,
                    'ref_code' => Random::generate(10,'A-Z0-9'),
                    'identification_image' => [],
                    'password' => Hash::make('password'),
                    'user_level_id' => Str::uuid()->toString(),
                    'created_at' => now(),
                    'updated_at' => now()
                ];
                $user = $this->userRepository->create($userData);
            }


        } else {
            $user = $this->userRepository->findOneBy(criteria: ['phone' => $request->phone_or_email, 'user_type' => DRIVER]);
            if($user==null){
                $userData = [
                    'phone' => $request->phone_or_email,
                    'loyalty_points' => 0,
                    'user_type' => 'driver',
                    'current_language_key' => 'fr',
                    'failed_attempt' => 0,
                    'is_temp_blocked' => 0,
                    'is_active' => 1,
                    'identification_image' => [],
                    'ref_code' => Random::generate(10,'A-Z0-9'),
                    'password' => Hash::make('password'),
                    'user_level_id' => Str::uuid()->toString(),
                    'created_at' => now(),
                    'updated_at' => now()
                ];
                $user = $this->userRepository->create($userData);
            }


        }
       /* $otp = env('APP_MODE') == 'live' ? rand(100000, 999999) : '000000';
        $otpData = [
            'phone_or_email' => $request->phone_or_email,
            'otp' => $otp,
            'expires_at' => Carbon::now()->addMinutes(10),
            'failed_attempt' => 0,
           // 'is_used' => false,
            'is_temp_blocked' => false,
            'created_at' => now(),
            'updated_at' => now()
        ];

        $otpRecord = DB::table('otp_verifications')->insert($otpData);
*/
        return $user;
    }


//    public function checkClientRoute($request)
//    {
//        $route = str_contains($request->route()?->getPrefix(), 'customer');
//
//        if ($route) {
//            return $this->userRepository->findOneBy([
//                'phone' => $request->phone_or_email,
//                'user_type' => CUSTOMER
//            ]);
//        } else {
//            return $this->userRepository->findOneBy([
//                'phone' => $request->phone_or_email,
//                'user_type' => DRIVER
//            ]);
//        }
//    }
    private function generateOtp($phone, $otp)
    {
        $expires_at = env('APP_MODE') == 'live' ? 3 : 1000;
        $attributes = [
            'phone_or_email' => $phone,
            'otp' => $otp,
            'expires_at' => Carbon::now()->addMinutes($expires_at),
        ];
        $verification = $this->otpVerificationRepository->findOneBy(['phone_or_email' => $phone]);
        if ($verification) {
            $verification->delete();
        }
        $this->otpVerificationRepository->create(data: $attributes);
        return $otp;
    }

    public function updateLoginUser(string|int $id, array $data): ?Model
    {
        return $this->userRepository->update(id: $id, data: $data);
    }


    public function sendOtpToClient($userOrPhone, $type = null)
    {
        // Accept either a User object or a phone string
        if (is_object($userOrPhone)) {
            $phone = $userOrPhone->phone;
        } else {
            $phone = $userOrPhone;
        }

        if ($type == 'trip') {
            $otp = rand(1000, 9999);
            if (self::send($phone, $otp) == "not_found") {
                return $this->generateOtp($phone, $otp);
            }
            return $this->generateOtp($phone, $otp);
        }

        // Générer systématiquement un OTP de 6 chiffres aléatoire
        $otp = rand(100000, 999999);

        // Envoi via Infobip WhatsApp (prioritaire)
        // Nettoyer le numéro : retirer les non-chiffres, ajouter l'indicatif CI si absent
        $cleaned = preg_replace('/[^0-9]/', '', $phone);
        if (strpos($cleaned, '225') !== 0) {
            $cleaned = '225' . ltrim($cleaned, '0');
        }
        InfobipService::sendOtpWhatsApp($cleaned, (string) $otp);

        // Envoi SMS via gateway existante (fallback)
        self::send($phone, $otp);

        return $this->generateOtp($phone, $otp);
    }

   /* public function sendOtpToClient($phone, $type = null)
    {
        // Cette méthode peut maintenant accepter soit un objet User, soit un numéro de téléphone
        $phoneNumber = is_object($phone) ? $phone->phone : $phone;

        if ($type == 'trip') {
            $otp = env('APP_MODE') == 'live' ? rand(1000, 9999) : '0000';
            $this->generateOtp($phoneNumber, $otp, $type);
            return $otp;
        }

        $dataValues = $this->settingRepository->getBy(criteria: ['settings_type' => SMS_CONFIG]);
        if ($dataValues->where('live_values.status', 1)->isNotEmpty()) {
            $otp = rand(100000, 999999);
        } else {
            $otp = '000000';
        }

        $this->generateOtp($phoneNumber, $otp);
        return $otp;
    }*/
}
