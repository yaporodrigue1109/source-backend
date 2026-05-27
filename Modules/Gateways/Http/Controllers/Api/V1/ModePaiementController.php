<?php

namespace Modules\Gateways\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Modules\Gateways\Entities\ModePaiement;
use Illuminate\Support\Facades\Validator;

class ModePaiementController extends Controller
{
    public function index(): JsonResponse
    {
        $modes = ModePaiement::where('flag_mode_paiement', 1)->get();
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

    public function store(Request $request): JsonResponse
    {
        $v = Validator::make($request->all(), [
            'lib_mode_paiement' => 'required|string',
            'code_mode_paiement' => 'required|string',
            'logo_mode_paiement' => 'nullable|string',
            'flag_mode_paiement' => 'nullable|boolean',
        ]);
        if ($v->fails()) {
            return response()->json(responseFormatter(constant: DEFAULT_400, errors: errorProcessor($v)), 400);
        }

        $mode = ModePaiement::create([
            'id_mode_paiement' => (string) Str::uuid(),
            'lib_mode_paiement' => $request->lib_mode_paiement,
            'code_mode_paiement' => $request->code_mode_paiement,
            'logo_mode_paiement' => $request->logo_mode_paiement ?? null,
            'flag_mode_paiement' => $request->flag_mode_paiement ?? 1,
        ]);

        return response()->json(responseFormatter(DEFAULT_200, $mode), 200);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $mode = ModePaiement::where('id_mode_paiement', $id)->first();
        if (!$mode) {
            return response()->json(responseFormatter(constant: [
                'response_code' => 'mode_not_found_404', 'message' => 'Mode paiement not found'
            ]), 404);
        }

        $mode->update($request->only(['lib_mode_paiement','code_mode_paiement','logo_mode_paiement','flag_mode_paiement']));

        return response()->json(responseFormatter(DEFAULT_200, $mode), 200);
    }
}
