<?php

namespace Modules\Gateways\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Gateways\Entities\Setting;

class PaymentMethodsController extends Controller
{
    private Setting $setting;

    public function __construct(Setting $setting)
    {
        $this->setting = $setting;
    }

    /**
     * Return available payment methods for driver app
     */
    public function getPaymentMethods(): JsonResponse
    {
        // Prefer the dedicated mode_paiement table if present
        try {
            if (class_exists('\Modules\\Gateways\\Entities\\ModePaiement')) {
                $modes = \Modules\Gateways\Entities\ModePaiement::where('flag_mode_paiement', 1)->get();
                if ($modes->isNotEmpty()) {
                    $data = $modes->map(function($m){
                        return [
                            'gateway' => $m->code_mode_paiement,
                            'gatewayTitle' => $m->lib_mode_paiement,
                            'gatewayImage' => $m->logo_mode_paiement,
                            'is_active' => (int)$m->flag_mode_paiement,
                        ];
                    })->values()->toArray();
                    return response()->json(responseFormatter(DEFAULT_200, $data), 200);
                }
            }
        } catch (\Throwable $e) {
            // ignore and fallback to settings
        }

        // try to get configured payment gateways from settings as fallback
        $gateways = $this->setting->where('settings_type', PAYMENT_CONFIG)->where('is_active', 1)->get();
        $data = [];
        if ($gateways->isNotEmpty()) {
            foreach ($gateways as $g) {
                $additional = is_array($g->additional_data) ? $g->additional_data : (@json_decode($g->additional_data, true) ?: []);
                $data[] = [
                    'gateway' => $g->key_name,
                    'gatewayTitle' => $additional['title'] ?? strtoupper($g->key_name),
                    'gatewayImage' => $additional['image'] ?? null,
                    'is_active' => (int)$g->is_active,
                ];
            }
        } else {
            // fallback default: include WAVE as test gateway
            $data[] = [
                'gateway' => 'wave',
                'gatewayTitle' => 'WAVE',
                'gatewayImage' => null,
                'is_active' => 1,
            ];
        }

        return response()->json(responseFormatter(DEFAULT_200, $data), 200);
    }
}
