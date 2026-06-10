<?php

namespace Modules\Gateways\Service;

use Illuminate\Support\Facades\Http;

class OrangeMoneyService
{
    protected array $config;

    public function __construct()
    {
        $this->config = (array) config('services.orange_money', []);
    }

    private function getAccessToken(): ?string
    {
        $consumerKey = (string) ($this->config['consumer_key'] ?? '');
        $consumerSecret = (string) ($this->config['consumer_secret'] ?? '');
        $apiUrl = rtrim((string) ($this->config['api_url'] ?? ''), '/');

        if ($consumerKey === '' || $consumerSecret === '' || $apiUrl === '') {
            return null;
        }

        $credentials = base64_encode($consumerKey . ':' . $consumerSecret);
        $response = Http::withHeaders([
            'Authorization' => 'Basic ' . $credentials,
            'Content-Type' => 'application/x-www-form-urlencoded',
        ])->asForm()->post($apiUrl . '/oauth/v3/token', [
            'grant_type' => 'client_credentials',
        ]);

        if (!$response->successful()) {
            return null;
        }

        return $response->json('access_token');
    }

    public function createPayment(
        float $amount,
        string $transactionId,
        string $reference = 'Soutraly VTC Course',
        ?string $returnUrl = null,
        ?string $cancelUrl = null,
        ?string $notifUrl = null
    ): array
    {
        $token = $this->getAccessToken();
        if (!$token) {
            return [
                'success' => false,
                'error' => 'Unable to authenticate with Orange API',
            ];
        }

        $apiUrl = rtrim((string) ($this->config['api_url'] ?? ''), '/');
        $payload = [
            'merchant_key' => (string) ($this->config['merchant_key'] ?? ''),
            'currency' => 'OUV',
            'order_id' => $transactionId,
            'amount' => (int) $amount,
            'return_url' => (string) ($returnUrl ?: ($this->config['return_url'] ?? '')),
            'cancel_url' => (string) (($cancelUrl ?: ($this->config['cancel_url'] ?? '')) ?: ($returnUrl ?: ($this->config['return_url'] ?? ''))),
            'notif_url' => (string) ($notifUrl ?: ($this->config['notif_url'] ?? '')),
            'lang' => 'fr',
            'reference' => $reference,
        ];

        $endpoint = $apiUrl . '/orange-money-webpay/dev/v1/webpayment';
        $response = Http::withToken($token)
            ->acceptJson()
            ->post($endpoint, $payload);

        $data = $response->json() ?? [];
        if (!$response->successful()) {
            return [
                'success' => false,
                'error' => 'Unable to create Orange Money payment',
                'status' => $response->status(),
                'raw' => $data,
            ];
        }

        return [
            'success' => true,
            'raw' => $data,
            'launch_url' => $data['payment_url']
                ?? $data['pay_token_url']
                ?? $data['data']['payment_url']
                ?? null,
            'pay_token' => $data['pay_token'] ?? $data['data']['pay_token'] ?? null,
            'order_id' => $transactionId,
        ];
    }
}
