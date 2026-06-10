<?php


use Illuminate\Support\Facades\Http;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Modules\UserManagement\Entities\AppNotification;
use Illuminate\Support\Facades\Cache;

if (!function_exists('sendDeviceNotification')) {
    function sendDeviceNotification($fcm_token, $title, $description, $status, $image = null, $ride_request_id = null, $type = null, $notification_type = null, $action = null, $user_id = null, $user_name = null, array $notificationData = []): bool|string
    {
        if ($user_id) {
            AppNotification::create([
                'user_id' => $user_id,
                'ride_request_id' => $ride_request_id,
                'title' => $title ?? 'Title Not Found',
                'description' => $description ?? 'Description Not Found',
                'type' => $type,
                'notification_type' => $notification_type,
                'action' => $action,
                'is_read' => 0,
            ]);
        }
        $imageUrl = $image ? asset("storage/app/public/push-notification/$image") : null;

        $postData = [
            'message' => [
                'token' => $fcm_token,
                'data' => [
                    'title' => (string)$title,
                    'body' => (string)$description,
                    'status' => (string)$status,
                    "ride_request_id" => (string)$ride_request_id,
                    "type" => (string)$type,
                    "code" => (string)($notificationData['code'] ?? ''),
                    "user_name" => (string)$user_name,
                    "title_loc_key" => (string)$ride_request_id,
                    "body_loc_key" => (string)$type,
                    "image" => (string)$imageUrl,
                    "action" => (string)$action,
                    "reward_type" => (string)($notificationData['reward_type'] ?? null),
                    "reward_amount" => (string)($notificationData['reward_amount'] ?? 0),
                    "next_level" => (string)($notificationData['next_level'] ?? null),
                    "sound" => "notification.wav",
                    "android_channel_id" => "hexaride"
                ],
                'notification' => [
                    'title' => (string)$title,
                    'body' => (string)$description,
                    "image" => (string)$imageUrl,
                ],
                "android" => [
                    'priority' => 'high',
                    "notification" => [
                        "channel_id" => "hexaride",
                        "sound" => "notification.wav",
                        "icon" => "notification_icon",
                    ]
                ],
                "apns" => [
                    "payload" => [
                        "aps" => [
                            "sound" => "notification.wav"
                        ]
                    ],
                    'headers' => [
                        'apns-priority' => '10',
                    ],
                ],
            ]
        ];
        return sendNotificationToHttp($postData);
    }
}

if (!function_exists('sendTopicNotification')) {
    function sendTopicNotification($topic, $title, $description, $image = null, $ride_request_id = null, $type = null, $sentBy = null, $tripReferenceId = null, $route = null, $action = null, $status = null): bool|string
    {

        $imageURL = $image ? asset('storage/app/public/push-notification/' . $image) : null;
        $postData = [
            'message' => [
                'topic' => $topic,
                'data' => [
                    'title' => (string)$title,
                    'body' => (string)$description,
                    "ride_request_id" => (string)$ride_request_id,
                    "type" => (string)$type,
                    "title_loc_key" => (string)$ride_request_id,
                    "body_loc_key" => (string)$type,
                    "image" => (string)$imageURL,
                    "sound" => "notification.wav",
                    "android_channel_id" => "hexaride",
                    "sent_by" => (string)$sentBy,
                    "trip_reference_id" => (string)$tripReferenceId,
                    "route" => (string)$route,
                    "action" => (string)$action,
                    'status' => (string)$status,
                ],
                'notification' => [
                    'title' => (string)$title,
                    'body' => (string)$description,
                    "image" => (string)$imageURL,
                ],
                "android" => [
                    'priority' => 'high',
                    "notification" => [
                        "channelId" => "hexaride"
                    ]
                ],
                "apns" => [
                    "payload" => [
                        "aps" => [
                            "sound" => "notification.wav"
                        ]
                    ],
                    'headers' => [
                        'apns-priority' => '10',
                    ],
                ],
            ]
        ];
        return sendNotificationToHttp($postData);
    }
}

/**
 * @param string $url
 * @param string $postdata
 * @param array $header
 * @return bool|string
 */
function sendCurlRequest(string $url, string $postdata, array $header): string|bool
{
    $ch = curl_init();
    $timeout = 120;
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
    curl_setopt($ch, CURLOPT_POSTFIELDS, $postdata);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $header);

    // Get URL content
    $result = curl_exec($ch);
    curl_close($ch);

    return $result;
}

function sendNotificationToHttp(array|null $data): bool|string|null
{
    $key = Cache::rememberForever('server_key', function () {
        $rawServerKey = businessConfig('server_key')?->value;

        if (is_object($rawServerKey)) {
            return $rawServerKey;
        }

        if (is_array($rawServerKey)) {
            return (object)$rawServerKey;
        }

        if (is_string($rawServerKey)) {
            $decoded = json_decode($rawServerKey);
            return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
        }

        return null;
    });

    if (!$key) {
        \Illuminate\Support\Facades\Log::error('[DISPATCH_TRACE][FCM_SERVER_KEY_MISSING]');
        return false;
    }

    $accessTokenData = Cache::get('firebase_access_token');

    if ($accessTokenData && isset($accessTokenData['access_token']) && isset($accessTokenData['expires_at'])) {
        $expiresAt = $accessTokenData['expires_at'];
        if ($expiresAt > time()) {
            $accessToken = $accessTokenData['access_token'];
        } else {
            $accessToken = fetchAndCacheAccessToken($key);
        }
    } else {
        $accessToken = fetchAndCacheAccessToken($key);
    }

    if (!$accessToken) {
        \Illuminate\Support\Facades\Log::error('[DISPATCH_TRACE][FCM_NO_ACCESS_TOKEN]', [
            'project_id' => $key->project_id ?? null,
            'trip_id' => $data['message']['data']['ride_request_id'] ?? null,
            'action' => $data['message']['data']['action'] ?? null,
            'token_masked' => isset($data['message']['token'])
                ? (strlen($data['message']['token']) > 18
                    ? substr($data['message']['token'], 0, 12) . '...' . substr($data['message']['token'], -6)
                    : $data['message']['token'])
                : null,
        ]);
        return false;
    }

    $url = 'https://fcm.googleapis.com/v1/projects/' . $key->project_id . '/messages:send';
    $headers = [
        'Authorization' => 'Bearer ' . $accessToken,
        'Content-Type' => 'application/json',
    ];

    $token = $data['message']['token'] ?? null;
    $maskedToken = $token
        ? (strlen($token) > 18
            ? substr($token, 0, 12) . '...' . substr($token, -6)
            : $token)
        : null;
    $action = $data['message']['data']['action'] ?? null;
    $tripId = $data['message']['data']['ride_request_id'] ?? null;

    try {
        $response = Http::withHeaders($headers)->async()->post($url, $data)->wait();
        if ($response->successful()) {
            \Illuminate\Support\Facades\Log::info('[DISPATCH_TRACE][FCM_RESPONSE_OK]', [
                'project_id' => $key->project_id ?? null,
                'trip_id' => $tripId,
                'action' => $action,
                'token_masked' => $maskedToken,
                'status_code' => $response->status(),
                'response' => $response->json(),
            ]);
            return true;
        }

        \Illuminate\Support\Facades\Log::error('[DISPATCH_TRACE][FCM_RESPONSE_ERROR]', [
            'project_id' => $key->project_id ?? null,
            'trip_id' => $tripId,
            'action' => $action,
            'token_masked' => $maskedToken,
            'status_code' => $response->status(),
            'response' => $response->json(),
            'response_raw' => $response->body(),
        ]);
        return false;
    } catch (\Exception $exception) {
        \Illuminate\Support\Facades\Log::error('FCM Push failed', ['exception' => $exception]);
        return false;
    }
}

function fetchAndCacheAccessToken($key)
{
    $accessTokenData = getAccessToken($key);

    if ($accessTokenData['status'] && isset($accessTokenData['data'])) {
        $expiresAt = time() + 3600;
        $data = [
            'access_token' => $accessTokenData['data'],
            'expires_at' => $expiresAt
        ];

        Cache::put('firebase_access_token', $data, 55);
        return $accessTokenData['data'];
    }

    \Illuminate\Support\Facades\Log::error('[DISPATCH_TRACE][FCM_TOKEN_FETCH_FAILED]', [
        'status' => $accessTokenData['status'] ?? null,
        'error' => $accessTokenData['error'] ?? 'unknown',
        'error_description' => $accessTokenData['error_description'] ?? null,
    ]);
    return false;
}

function getAccessToken($key): array|string
{
    $serviceAccount = is_array($key) ? $key : (array)$key;

    $privateKey = $serviceAccount['private_key'] ?? null;
    if ($privateKey) {
        $privateKey = trim($privateKey, "\"' \t\r\n");
        $privateKey = str_replace("\\n", "\n", $privateKey);
        $privateKey = str_replace("\r\n", "\n", $privateKey);
        $privateKey = str_replace("\r", "\n", $privateKey);
        $serviceAccount['private_key'] = $privateKey;
    }

    $pemFirstLine = $privateKey ? strtok($privateKey, "\n") : null;
    $pemValid = $privateKey && (
        str_contains($privateKey, '-----BEGIN RSA PRIVATE KEY-----') ||
        str_contains($privateKey, '-----BEGIN PRIVATE KEY-----')
    );
    \Illuminate\Support\Facades\Log::info('[DISPATCH_TRACE][FCM_KEY_DEBUG]', [
        'client_email' => $serviceAccount['client_email'] ?? null,
        'project_id' => $serviceAccount['project_id'] ?? null,
        'private_key_id' => $serviceAccount['private_key_id'] ?? null,
        'pem_first_line' => $pemFirstLine,
        'pem_valid' => $pemValid,
        'key_length' => $privateKey ? strlen($privateKey) : 0,
    ]);

    try {
        $credentials = new ServiceAccountCredentials(
            ['https://www.googleapis.com/auth/firebase.messaging'],
            $serviceAccount
        );
        $tokenData = $credentials->fetchAuthToken();

        if (!empty($tokenData['access_token'])) {
            return [
                'status' => true,
                'data' => $tokenData['access_token'],
            ];
        }

        return [
            'status' => false,
            'error' => $tokenData['error'] ?? 'token_fetch_failed',
            'error_description' => $tokenData['error_description'] ?? ($tokenData['error_summary'] ?? json_encode($tokenData)),
        ];
    } catch (\Throwable $exception) {
        return [
            'status' => false,
            'error' => 'exception',
            'error_description' => $exception->getMessage(),
        ];
    }
}

function base64UrlEncode($data)
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}
