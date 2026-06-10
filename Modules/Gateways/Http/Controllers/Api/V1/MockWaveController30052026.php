<?php

namespace Modules\Gateways\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Modules\TransactionManagement\Entities\Transaction;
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

    /**
     * Create a real Wave checkout session and return its launch URL.
     * POST /api/v1/wave/checkout/session
     */
    public function createCheckoutSession(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|string',
            'amount' => 'required|numeric|gt:0',
            'currency' => 'nullable|string|size:3',
            'success_url' => 'nullable|url',
            'error_url' => 'nullable|url',
            'cancel_url' => 'nullable|url',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 400);
        }

        $launchUrl = (string) config('services.wave.launch_url', env('WAVE_LAUNCH_URL'));
        $apiKey = (string) config('services.wave.api_key', env('WAVE_API_KEY'));
        $apiSignatureSecret = (string) config('services.wave.api_signature_secret', env('WAVE_API_SIGNATURE_SECRET'));

        if ($launchUrl === '' || $apiKey === '' || $apiSignatureSecret === '') {
            return response()->json(responseFormatter(constant: DEFAULT_400, errors: [[
                'code' => 'wave_config_missing',
                'message' => 'Wave launch url, api key or api signature secret is not configured',
            ]]), 400);
        }

        $amount = (float) $request->amount;
        $currency = strtoupper((string) ($request->input('currency') ?? 'XOF'));
        $appUrl = rtrim((string) config('app.url', env('APP_URL', 'https://soutralyvtc.com')), '/');

        $successUrl = (string) ($request->input('success_url') ?: ($appUrl . '/wave/success'));
        $errorFallbackUrl = (string) ($request->input('cancel_url') ?: ($appUrl . '/wave/cancel'));
        $errorUrl = (string) ($request->input('error_url') ?: $errorFallbackUrl);

        // Attach the user id in redirect URLs so webhook can recover payer context if Wave omits reference fields.
        $successUrl = $this->appendQueryParam($successUrl, 'user_id', (string) $request->user_id);
        $errorUrl = $this->appendQueryParam($errorUrl, 'user_id', (string) $request->user_id);

        $payload = [
            'amount' => (string) $amount,
            'currency' => $currency,
            'success_url' => $successUrl,
            'error_url' => $errorUrl,
        ];

        try {
            $jsonBody = json_encode($payload, JSON_UNESCAPED_SLASHES);
            if ($jsonBody === false) {
                return response()->json(responseFormatter(constant: DEFAULT_400, errors: [[
                    'code' => 'wave_payload_invalid',
                    'message' => 'Unable to encode wave payload',
                ]]), 400);
            }

            $timestamp = (string) time();
            $signature = hash_hmac('sha256', $timestamp . $jsonBody, $apiSignatureSecret);

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Wave-Signature' => "t={$timestamp},v1={$signature}",
                'Content-Type' => 'application/json',
            ])->acceptJson()->withBody($jsonBody, 'application/json')->post($launchUrl);

            if (!$response->successful()) {
                Log::error('Wave checkout create failed', [
                    'status' => $response->status(),
                    'body' => $response->json(),
                ]);

                return response()->json(responseFormatter(constant: DEFAULT_400, errors: [[
                    'code' => 'wave_checkout_create_failed',
                    'message' => 'Unable to create wave checkout session',
                ]]), 400);
            }

            $data = $response->json();

            return response()->json(responseFormatter(DEFAULT_200, [
                'launch_url' => $data['data']['wave_launch_url']
                    ?? $data['data']['checkout_url']
                    ?? $data['wave_launch_url']
                    ?? $data['checkout_url']
                    ?? null,
                'session_id' => $data['data']['id'] ?? $data['id'] ?? null,
                'raw' => $data,
            ]), 200);
        } catch (\Throwable $e) {
            Log::error('Wave checkout create exception', ['message' => $e->getMessage()]);

            return response()->json(responseFormatter(constant: DEFAULT_400, errors: [[
                'code' => 'wave_checkout_exception',
                'message' => $e->getMessage(),
            ]]), 400);
        }
    }

    /**
     * Wave webhook endpoint.
     * POST /api/v1/wave/webhook
     */
    public function webhook(Request $request): JsonResponse
    {
        $payload = $request->getContent();
        $waveSignature = $request->header('Wave-Signature');
        $webhookSecret = (string) config('services.wave.webhook_secret', env('WAVE_WEBHOOK_SECRET'));

        if (!$waveSignature) {
            Log::warning('Wave Webhook: missing signature');
            return response()->json(['error' => 'No signature'], 400);
        }

        if ($webhookSecret === '') {
            Log::error('Wave Webhook: missing webhook secret configuration');
            return response()->json(['error' => 'Missing webhook secret'], 500);
        }

        $parts = explode(',', $waveSignature);
        if (count($parts) < 2) {
            return response()->json(['error' => 'Invalid signature format'], 400);
        }

        $timestamp = str_replace('t=', '', $parts[0]);
        $signatureV1 = str_replace('v1=', '', $parts[1]);

        $signedPayload = $timestamp . $payload;
        $expectedSignature = hash_hmac('sha256', $signedPayload, $webhookSecret);

        if (!hash_equals($expectedSignature, $signatureV1)) {
            Log::error('Wave Webhook: invalid signature');
            return response()->json(['error' => 'Invalid signature'], 401);
        }

        $data = json_decode($payload, true);
        $eventType = $data['type'] ?? '';

        if ($eventType !== 'checkout.session.completed') {
            Log::info('Wave Webhook: ignored event', ['type' => $eventType]);
            return response()->json(['status' => 'success'], 200);
        }

        $session = $data['data'] ?? [];
        $clientReferenceId = $this->resolveWaveUserId($session);
        $paymentStatus = (string) ($session['payment_status'] ?? '');
        $sessionId = (string) ($session['id'] ?? '');
        $amount = $this->resolveWaveAmount($session);

        if ($clientReferenceId === '' || $amount <= 0) {
            Log::warning('Wave Webhook: invalid session payload', ['session' => $session]);
            return response()->json(['status' => 'success'], 200);
        }

        if ($paymentStatus !== 'succeeded' && $paymentStatus !== 'successful') {
            Log::info('Wave Webhook: session not successful', ['payment_status' => $paymentStatus]);
            return response()->json(['status' => 'success'], 200);
        }

        $reference = $sessionId !== ''
            ? ('WAVE-SESSION-' . $sessionId)
            : ('WAVE-REF-' . $clientReferenceId . '-' . ($session['payment_intent'] ?? $timestamp));

        // Idempotency: if already credited with this reference, ignore.
        $alreadyProcessed = Transaction::query()
            ->where('attribute', 'fund_added_digitally')
            ->where('user_id', $clientReferenceId)
            ->where('reference', $reference)
            ->exists();

        if ($alreadyProcessed) {
            Log::info('Wave Webhook: duplicate ignored', ['reference' => $reference]);
            return response()->json(['status' => 'success'], 200);
        }

        try {
            if (!function_exists('customerWalletUpdate')) {
                Log::error('Wave Webhook: customerWalletUpdate helper not available');
                return response()->json(['status' => 'success'], 200);
            }

            customerWalletUpdate([
                'payment_amount' => $amount,
                'payer_id' => $clientReferenceId,
                'reference' => $reference,
            ]);

            Log::info('Wave Webhook: wallet credited', [
                'user_id' => $clientReferenceId,
                'amount' => $amount,
                'reference' => $reference,
            ]);
        } catch (\Throwable $e) {
            Log::error('Wave Webhook processing failed', [
                'message' => $e->getMessage(),
                'user_id' => $clientReferenceId,
                'amount' => $amount,
            ]);
        }

        return response()->json(['status' => 'success'], 200);
    }

    private function resolveWaveAmount(array $session): float
    {
        $rawAmount = $session['amount']
            ?? $session['amount_total']
            ?? $session['payment_amount']
            ?? 0;

        return (float) $rawAmount;
    }

    private function resolveWaveUserId(array $session): string
    {
        $clientReferenceId = (string) ($session['client_reference_id'] ?? '');
        if ($clientReferenceId !== '') {
            return $clientReferenceId;
        }

        $metadataUserId = (string) (($session['metadata']['user_id'] ?? ''));
        if ($metadataUserId !== '') {
            return $metadataUserId;
        }

        $successUserId = $this->extractQueryParamFromUrl((string) ($session['success_url'] ?? ''), 'user_id');
        if ($successUserId !== '') {
            return $successUserId;
        }

        return $this->extractQueryParamFromUrl((string) ($session['error_url'] ?? ''), 'user_id');
    }

    private function appendQueryParam(string $url, string $key, string $value): string
    {
        if ($url === '' || $value === '') {
            return $url;
        }

        $parts = parse_url($url);
        if ($parts === false) {
            return $url;
        }

        $query = [];
        if (isset($parts['query'])) {
            parse_str($parts['query'], $query);
        }
        $query[$key] = $value;
        $newQuery = http_build_query($query);

        $rebuilt = '';
        if (isset($parts['scheme'])) {
            $rebuilt .= $parts['scheme'] . '://';
        }
        if (isset($parts['user'])) {
            $rebuilt .= $parts['user'];
            if (isset($parts['pass'])) {
                $rebuilt .= ':' . $parts['pass'];
            }
            $rebuilt .= '@';
        }
        if (isset($parts['host'])) {
            $rebuilt .= $parts['host'];
        }
        if (isset($parts['port'])) {
            $rebuilt .= ':' . $parts['port'];
        }
        $rebuilt .= $parts['path'] ?? '';
        if ($newQuery !== '') {
            $rebuilt .= '?' . $newQuery;
        }
        if (isset($parts['fragment'])) {
            $rebuilt .= '#' . $parts['fragment'];
        }

        return $rebuilt;
    }

    private function extractQueryParamFromUrl(string $url, string $key): string
    {
        if ($url === '') {
            return '';
        }

        $parts = parse_url($url);
        if ($parts === false || !isset($parts['query'])) {
            return '';
        }

        $query = [];
        parse_str($parts['query'], $query);

        return isset($query[$key]) ? (string) $query[$key] : '';
    }
}
