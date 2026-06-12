<?php

namespace Modules\Gateways\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Modules\Gateways\Entities\PaymentOrder;
use Modules\Gateways\Service\OrangeMoneyService;
use Modules\TransactionManagement\Entities\Transaction;
use Modules\UserManagement\Entities\User;
use Modules\UserManagement\Entities\UserAccount;

class MockWaveController extends Controller
{
    public function __construct(private readonly OrangeMoneyService $orangeMoneyService)
    {
    }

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
     * Unified wallet top-up initiation endpoint.
     * POST /api/v1/payments/initiate
     */
    public function initiatePayment(Request $request): JsonResponse
    {
        $input = $request->all();

        // If payment number is missing, auto-fill it from user's phone when available.
        if (empty($input['payment_number']) && !empty($input['user_id'])) {
            $user = User::query()->find($input['user_id']);
            if ($user && !empty($user->phone)) {
                $input['payment_number'] = $this->normalizePaymentNumber((string) $user->phone);
            }
        } elseif (!empty($input['payment_number'])) {
            $input['payment_number'] = $this->normalizePaymentNumber((string) $input['payment_number']);
        }

        $request->merge($input);

        $validator = Validator::make($request->all(), [
            'user_id' => 'required|string',
            'amount' => 'required|numeric|min:100',
            'payment_method' => 'required|in:wave,orange_money',
            'payment_number' => 'nullable|digits:10',
            'currency' => 'nullable|string|size:3',
            'success_url' => 'nullable|string|max:500',
            'error_url' => 'nullable|string|max:500',
            'cancel_url' => 'nullable|string|max:500',
        ], [
            'user_id.required' => 'le user du chauffeur est obligatoire',
            'amount.required' => 'le montant de la transaction est obligatoire',
            'amount.min' => 'le montant de la transaction doit etre au minimum 100',
            'payment_method.required' => 'le choix de la methode de paiement est obligatoire',
        ]);

        $validator->after(function ($validator) use ($request) {
            $this->validateRedirectUrls($validator, $request);
        });

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 400);
        }

        if ($request->payment_method === 'wave') {
            // Keep existing Wave flow untouched.
            return $this->createCheckoutSession($request);
        }

        return $this->createOrangeCheckoutSession($request);
    }

    /**
     * Create an Orange Money checkout session and return launch URL.
     */
    public function createOrangeCheckoutSession(Request $request): JsonResponse
    {
        $amount = (float) $request->input('amount');
        $userId = (string) $request->input('user_id');
        $paymentNumber = $this->normalizePaymentNumber((string) ($request->input('payment_number') ?? ''));

        $orderId = 'OM' . now()->format('ymdHis') . strtoupper(Str::random(8));
        $appUrl = rtrim((string) config('app.url', env('APP_URL', 'https://soutralyvtc.com')), '/');

        $returnUrl = (string) ($request->input('success_url') ?: ($appUrl . '/payments/om/callback'));
        $cancelUrl = (string) ($request->input('cancel_url') ?: ($appUrl . '/payments/om/cancel'));
        $notifUrl = (string) config('services.orange_money.notif_url', env('OM_NOTIF_URL', $appUrl . '/api/payments/om/webhook'));

        // Ensure webhook/redirect can recover user and order context.
        $returnUrl = $this->appendQueryParam($returnUrl, 'user_id', $userId);
        $returnUrl = $this->appendQueryParam($returnUrl, 'order_id', $orderId);

        $cancelUrl = $this->appendQueryParam($cancelUrl, 'user_id', $userId);
        $cancelUrl = $this->appendQueryParam($cancelUrl, 'order_id', $orderId);

        $notifUrl = $this->appendQueryParam($notifUrl, 'user_id', $userId);
        $notifUrl = $this->appendQueryParam($notifUrl, 'order_id', $orderId);

        if ($paymentNumber !== '') {
            $notifUrl = $this->appendQueryParam($notifUrl, 'payment_number', $paymentNumber);
        }

        $paymentOrder = PaymentOrder::query()->create([
            'user_id' => $userId,
            'payment_method' => 'orange_money',
            'amount' => $amount,
            'currency' => strtoupper((string) ($request->input('currency') ?? 'XOF')),
            'payment_number' => $paymentNumber,
            'provider_order_id' => $orderId,
            'status' => 'initiated',
            'request_payload' => [
                'amount' => $amount,
                'user_id' => $userId,
                'payment_number' => $paymentNumber,
                'return_url' => $returnUrl,
                'cancel_url' => $cancelUrl,
                'notif_url' => $notifUrl,
            ],
        ]);

        $reference = 'Soutraly VTC Wallet';
        $result = $this->orangeMoneyService->createPayment(
            amount: $amount,
            transactionId: $orderId,
            reference: $reference,
            returnUrl: $returnUrl,
            cancelUrl: $cancelUrl,
            notifUrl: $notifUrl,
        );

        if (!($result['success'] ?? false)) {
            Log::error('Orange checkout create failed', ['payload' => $result]);

            $paymentOrder->update([
                'status' => 'failed',
                'error_code' => 'orange_checkout_create_failed',
                'error_message' => (string) ($result['error'] ?? 'Unable to create orange checkout session'),
                'response_payload' => $result,
            ]);

            return response()->json(responseFormatter(constant: DEFAULT_400, errors: [[
                'code' => 'orange_checkout_create_failed',
                'message' => (string) ($result['error'] ?? 'Unable to create orange checkout session'),
            ]]), 400);
        }

        $paymentOrder->update([
            'status' => 'pending',
            'launch_url' => $result['launch_url'] ?? null,
            'response_payload' => $result,
        ]);

        return response()->json(responseFormatter(DEFAULT_200, [
            'payment_method' => 'orange_money',
            'launch_url' => $result['launch_url'] ?? null,
            'order_id' => $result['order_id'] ?? $orderId,
            'pay_token' => $result['pay_token'] ?? null,
            'payment_order_id' => $paymentOrder->id,
            'raw' => $result['raw'] ?? null,
        ]), 200);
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
            'success_url' => 'nullable|string|max:500',
            'error_url' => 'nullable|string|max:500',
            'cancel_url' => 'nullable|string|max:500',
        ]);

        $validator->after(function ($validator) use ($request) {
            $this->validateRedirectUrls($validator, $request);
        });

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
        $defaultSuccessUrl = rtrim((string) config('app.url', env('APP_URL', 'https://soutralyvtc.com')), '/') . '/wave/success';
        $defaultErrorUrl = rtrim((string) config('app.url', env('APP_URL', 'https://soutralyvtc.com')), '/') . '/wave/cancel';

        $successUrl = $this->normalizeWaveRedirectUrl(
            (string) $request->input('success_url', ''),
            $defaultSuccessUrl
        );
        $errorFallbackUrl = $this->normalizeWaveRedirectUrl(
            (string) $request->input('cancel_url', ''),
            $defaultErrorUrl
        );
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

        $paymentNumber = $this->normalizePaymentNumber((string) ($request->input('payment_number') ?? ''));
        $paymentOrder = PaymentOrder::query()->create([
            'user_id' => (string) $request->user_id,
            'payment_method' => 'wave',
            'amount' => $amount,
            'currency' => $currency,
            'payment_number' => $paymentNumber,
            'status' => 'initiated',
            'request_payload' => $payload,
        ]);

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

                $paymentOrder->update([
                    'status' => 'failed',
                    'error_code' => 'wave_checkout_create_failed',
                    'error_message' => 'Unable to create wave checkout session',
                    'response_payload' => $response->json() ?? [],
                ]);

                return response()->json(responseFormatter(constant: DEFAULT_400, errors: [[
                    'code' => 'wave_checkout_create_failed',
                    'message' => 'Unable to create wave checkout session',
                ]]), 400);
            }

            $data = $response->json();
            $sessionId = $data['data']['id'] ?? $data['id'] ?? null;
            $launchUrlFromWave = $data['data']['wave_launch_url']
                ?? $data['data']['checkout_url']
                ?? $data['wave_launch_url']
                ?? $data['checkout_url']
                ?? null;

            $paymentOrder->update([
                'status' => 'pending',
                'provider_session_id' => $sessionId,
                'launch_url' => $launchUrlFromWave,
                'response_payload' => $data,
            ]);

            return response()->json(responseFormatter(DEFAULT_200, [
                'launch_url' => $launchUrlFromWave,
                'session_id' => $sessionId,
                'payment_order_id' => $paymentOrder->id,
                'raw' => $data,
            ]), 200);
        } catch (\Throwable $e) {
            Log::error('Wave checkout create exception', ['message' => $e->getMessage()]);

            $paymentOrder->update([
                'status' => 'failed',
                'error_code' => 'wave_checkout_exception',
                'error_message' => $e->getMessage(),
            ]);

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
        $paymentOrder = null;
        if ($sessionId !== '') {
            $paymentOrder = PaymentOrder::query()->where('provider_session_id', $sessionId)->first();
        }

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

            if ($paymentOrder) {
                $paymentOrder->update([
                    'reference' => $reference,
                    'status' => 'credited',
                    'webhook_payload' => $data,
                    'credited_at' => now(),
                ]);
            }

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

            if ($paymentOrder) {
                $paymentOrder->update([
                    'reference' => $reference,
                    'status' => 'credited',
                    'webhook_payload' => $data,
                    'credited_at' => now(),
                ]);
            }

            Log::info('Wave Webhook: wallet credited', [
                'user_id' => $clientReferenceId,
                'amount' => $amount,
                'reference' => $reference,
            ]);
        } catch (\Throwable $e) {
            if ($paymentOrder) {
                $paymentOrder->update([
                    'status' => 'failed',
                    'error_code' => 'wave_webhook_exception',
                    'error_message' => $e->getMessage(),
                    'webhook_payload' => $data,
                ]);
            }

            Log::error('Wave Webhook processing failed', [
                'message' => $e->getMessage(),
                'user_id' => $clientReferenceId,
                'amount' => $amount,
            ]);
        }

        return response()->json(['status' => 'success'], 200);
    }

    /**
     * Orange Money webhook endpoint.
     * POST /api/v1/payments/om/webhook
     */
    public function orangeMoneyWebhook(Request $request): JsonResponse
    {
        Log::info('Orange Money Webhook received', $request->all());

        $status = strtoupper((string) ($request->input('status') ?? $request->input('payment_status') ?? ''));
        $orderId = (string) ($request->input('order_id') ?? $request->input('txn_id') ?? $request->query('order_id', ''));
        $userId = (string) ($request->input('user_id') ?? $request->query('user_id', ''));
        $amount = $this->resolveOmAmount($request);
        $payload = $request->all();

        $paymentOrder = null;
        if ($orderId !== '') {
            $paymentOrder = PaymentOrder::query()->where('provider_order_id', $orderId)->first();
            if ($paymentOrder && $userId === '') {
                $userId = (string) $paymentOrder->user_id;
            }
            if ($paymentOrder && $amount <= 0) {
                $amount = (float) $paymentOrder->amount;
            }
        }

        if ($status !== 'SUCCESS' && $status !== 'SUCCEEDED' && $status !== 'SUCCESSFUL') {
            return response()->json(['message' => 'Payment failed or pending'], 400);
        }

        if ($userId === '' || $amount <= 0) {
            Log::warning('Orange Money Webhook: invalid payload', [
                'status' => $status,
                'order_id' => $orderId,
                'user_id' => $userId,
                'amount' => $amount,
            ]);
            return response()->json(['status' => 'success'], 200);
        }

        $reference = $orderId !== '' ? ('OM-ORDER-' . $orderId) : ('OM-REF-' . $userId . '-' . time());
        $alreadyProcessed = Transaction::query()
            ->where('attribute', 'fund_added_digitally')
            ->where('user_id', $userId)
            ->where('reference', $reference)
            ->exists();

        if ($alreadyProcessed) {
            Log::info('Orange Money Webhook: duplicate ignored', ['reference' => $reference]);

            if ($paymentOrder) {
                $paymentOrder->update([
                    'reference' => $reference,
                    'status' => 'credited',
                    'webhook_payload' => $payload,
                    'credited_at' => now(),
                ]);
            }

            return response()->json(['status' => 'success'], 200);
        }

        try {
            if (!function_exists('customerWalletUpdate')) {
                Log::error('Orange Money Webhook: customerWalletUpdate helper not available');
                return response()->json(['status' => 'success'], 200);
            }

            customerWalletUpdate([
                'payment_amount' => $amount,
                'payer_id' => $userId,
                'reference' => $reference,
            ]);

            if ($paymentOrder) {
                $paymentOrder->update([
                    'reference' => $reference,
                    'status' => 'credited',
                    'webhook_payload' => $payload,
                    'credited_at' => now(),
                ]);
            }

            Log::info('Orange Money Webhook: wallet credited', [
                'user_id' => $userId,
                'amount' => $amount,
                'reference' => $reference,
            ]);
        } catch (\Throwable $e) {
            if ($paymentOrder) {
                $paymentOrder->update([
                    'status' => 'failed',
                    'error_code' => 'orange_webhook_exception',
                    'error_message' => $e->getMessage(),
                    'webhook_payload' => $payload,
                ]);
            }

            Log::error('Orange Money Webhook processing failed', [
                'message' => $e->getMessage(),
                'user_id' => $userId,
                'amount' => $amount,
            ]);
        }

        return response()->json(['message' => 'Notification processed successfully'], 200);
    }

    private function resolveOmAmount(Request $request): float
    {
        $rawAmount = $request->input('amount')
            ?? $request->input('amount_total')
            ?? $request->input('payment_amount')
            ?? data_get($request->all(), 'data.amount')
            ?? data_get($request->all(), 'data.amount_total')
            ?? 0;

        return (float) $rawAmount;
    }

    private function normalizePaymentNumber(string $raw): string
    {
        if ($raw === '') {
            return '';
        }

        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if ($digits === '') {
            return '';
        }

        if (Str::startsWith($digits, '225') && strlen($digits) > 10) {
            $digits = substr($digits, 3);
        }

        if (strlen($digits) > 10) {
            $digits = substr($digits, -10);
        }

        return strlen($digits) === 10 ? $digits : '';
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

    private function validateRedirectUrls($validator, Request $request): void
    {
        foreach (['success_url', 'error_url', 'cancel_url'] as $field) {
            $url = (string) $request->input($field, '');
            if ($url !== '' && !$this->isAllowedWaveRedirectUrl($url)) {
                $validator->errors()->add($field, "The {$field} format is invalid.");
            }
        }
    }

    private function normalizeWaveRedirectUrl(string $url, string $fallback): string
    {
        if ($url === '') {
            return $fallback;
        }

        if ($this->isAllowedWaveRedirectUrl($url)) {
            return $url;
        }

        return $fallback;
    }

    private function isAllowedWaveRedirectUrl(string $url): bool
    {
        if ($url === '') {
            return true;
        }

        return (bool) filter_var($url, FILTER_VALIDATE_URL)
            && Str::startsWith(strtolower($url), 'https://');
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
