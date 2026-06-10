<?php

namespace Modules\Gateways\Library;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class InfobipService
{
    /**
     * Envoie un code OTP par WhatsApp via Infobip.
     *
     * @param  string  $phoneNumber  Numéro au format international sans + (ex: 22507XXXXXXXX)
     * @param  string  $otpCode      Code OTP à envoyer
     * @return bool
     */


    public static function sendOtpWhatsApp(string $phoneNumber, string $otpCode): bool
{
    $baseUrl = config('infobip.base_url');
    $apiKey  = config('infobip.api_key');
    $sender  = config('infobip.sender');

    if (empty($baseUrl) || empty($apiKey) || empty($sender)) {
        Log::warning('InfobipService: configuration manquante (base_url, api_key ou sender vide).');
        return false;
    }


    $response = Http::withHeaders([
        'Authorization' => $apiKey,
        'Content-Type'  => 'application/json',
        'Accept'        => 'application/json',
    ])->post("https://{$baseUrl}/whatsapp/1/message/template", [
        'messages' => [
            [
                'from'     => $sender,
                'to'       => $phoneNumber,
                'content'  => [
                    'templateName' => 'soutraly_info', // Ton nouveau template validé
                    'templateData' => [
                        'body' => [
                            'placeholders' => [$otpCode], // Injecte le code OTP dans la variable {{1}}
                        ],
                    ],
                    'language' => 'fr',
                ],
            ],
        ],
    ]);

    if ($response->successful()) {
        Log::info('InfobipService: OTP WhatsApp envoyé avec succès via soutraly_info à ' . $phoneNumber);
        return true;
    }

    Log::error('InfobipService: échec envoi OTP WhatsApp', [
        'phone'  => $phoneNumber,
        'status' => $response->status(),
        'error'  => $response->json(),
    ]);

    return false;
}

//     public static function sendOtpWhatsApp(string $phoneNumber, string $otpCode): bool
// {
//     $baseUrl = config('infobip.base_url');
//     $apiKey  = config('infobip.api_key');
//     $sender  = config('infobip.sender');

//     if (empty($baseUrl) || empty($apiKey) || empty($sender)) {
//         Log::warning('InfobipService: configuration manquante (base_url, api_key ou sender vide).');
//         return false;
//     }

//     $response = Http::withHeaders([
//         'Authorization' => $apiKey,
//         'Content-Type'  => 'application/json',
//         'Accept'        => 'application/json',
//     ])->post("https://{$baseUrl}/whatsapp/1/message/template", [
//         'messages' => [
//             [
//                 'from'     => $sender,
//                 'to'       => $phoneNumber,
//                 'content'  => [
//                     'templateName' => 'soutraly_otp',
//                     'templateData' => [
//                         'body' => [
//                             'placeholders' => [$otpCode],
//                         ],
//                         'buttons' => [
//                             [
//                                 'type' => 'URL',
//                                 'parameter' => $otpCode // Requis par Infobip, doit être identique au placeholder du body
//                             ]
//                         ],
//                     ],
//                     'language' => 'fr',
//                 ],
//             ],
//         ],
//     ]);

//     if ($response->successful()) {
//         Log::info('InfobipService: OTP WhatsApp envoyé avec succès à ' . $phoneNumber);
//         return true;
//     }

//     Log::error('InfobipService: échec envoi OTP WhatsApp', [
//         'phone'  => $phoneNumber,
//         'status' => $response->status(),
//         'error'  => $response->json(),
//     ]);

//     return false;
// }

// public static function sendOtpWhatsApp(string $phoneNumber, string $otpCode): bool
// {
//     $baseUrl = config('infobip.base_url');
//     $apiKey  = config('infobip.api_key');
//     $sender  = config('infobip.sender');

//     if (empty($baseUrl) || empty($apiKey) || empty($sender)) {
//         Log::warning('InfobipService: configuration manquante (base_url, api_key ou sender vide).');
//         return false;
//     }

//     // --- APPLICATION DU TEST 1 (Nettoyage du numéro) ---
//     // Si le numéro commence par 22501, 22505, 22507, on retire le '0' inutile pour le routage Meta
//     // Exemple : 2250709495198 devient 225709495198
//     if (preg_match('/^2250(1|5|7)/', $phoneNumber)) {
//         $phoneNumber = '225' . substr($phoneNumber, 4);
//     }

//     $response = Http::withHeaders([
//         'Authorization' => $apiKey,
//         'Content-Type'  => 'application/json',
//         'Accept'        => 'application/json',
//     ])->post("https://{$baseUrl}/whatsapp/1/message/template", [
//         'messages' => [
//             [
//                 'from'     => $sender,
//                 'to'       => $phoneNumber,
//                 'content'  => [
//                     'templateName' => 'soutraly_otp',
//                     'templateData' => [
//                         'body' => [
//                             'placeholders' => [$otpCode],
//                         ],
//                         'buttons' => [
//                             [
//                                 'type' => 'URL',
//                                 'index' => 0, // Entier obligatoire pour lier le bouton "Copier le code"
//                                 'parameter' => $otpCode
//                             ]
//                         ],
//                     ],
//                     'language' => 'fr',
//                 ],
//             ],
//         ],
//     ]);

//     if ($response->successful()) {
//         Log::info('InfobipService: OTP WhatsApp envoyé avec succès à ' . $phoneNumber);
//         return true;
//     }

//     Log::error('InfobipService: échec envoi OTP WhatsApp', [
//         'phone'  => $phoneNumber,
//         'status' => $response->status(),
//         'error'  => $response->json(),
//     ]);

//     return false;
// }

//     public static function sendOtpWhatsApp(string $phoneNumber, string $otpCode): bool
// {
//     $baseUrl = config('infobip.base_url');
//     $apiKey  = config('infobip.api_key');
//     $sender  = config('infobip.sender');

//     if (empty($baseUrl) || empty($apiKey) || empty($sender)) {
//         Log::warning('InfobipService: configuration manquante (base_url, api_key ou sender vide).');
//         return false;
//     }

//     $response = Http::withHeaders([
//         'Authorization' => $apiKey,
//         'Content-Type'  => 'application/json',
//         'Accept'        => 'application/json',
//     ])->post("https://{$baseUrl}/whatsapp/1/message/template", [
//         'messages' => [
//             [
//                 'from'     => $sender,
//                 'to'       => $phoneNumber,
//                 'content'  => [
//                     'templateName' => 'soutraly_otp',
//                     'templateData' => [
//                         'body' => [
//                             'placeholders' => [$otpCode],
//                         ],
//                         'buttons' => [
//                             [
//                                 'type' => 'URL', // Reste sur 'URL' car c'est un bouton "Copy Code"
//                                 'index' => 0,    // ENTIER : 0 désigne le tout premier bouton du template
//                                 'text' => $otpCode // Infobip attend souvent 'text' à la place de 'parameter' pour injecter la valeur dans le bouton
//                             ]
//                         ],
//                     ],
//                     'language' => 'fr',
//                 ],
//             ],
//         ],
//     ]);

//     if ($response->successful()) {
//         Log::info('InfobipService: OTP WhatsApp envoyé avec succès à ' . $phoneNumber);
//         return true;
//     }

//     Log::error('InfobipService: échec envoi OTP WhatsApp', [
//         'phone'  => $phoneNumber,
//         'status' => $response->status(),
//         'error'  => $response->json(),
//     ]);

//     return false;
// }


//     public static function sendOtpWhatsApp(string $phoneNumber, string $otpCode): bool
// {
//     $baseUrl = config('infobip.base_url');
//     $apiKey  = config('infobip.api_key');
//     $sender  = config('infobip.sender');

//     if (empty($baseUrl) || empty($apiKey) || empty($sender)) {
//         Log::warning('InfobipService: configuration manquante (base_url, api_key ou sender vide).');
//         return false;
//     }

//     $response = Http::withHeaders([
//         'Authorization' => $apiKey,
//         'Content-Type'  => 'application/json',
//         'Accept'        => 'application/json',
//     ])->post("https://{$baseUrl}/whatsapp/1/message/template", [
//         'messages' => [
//             [
//                 'from'     => $sender,
//                 'to'       => $phoneNumber,
//                 'content'  => [
//                     'templateName' => 'soutraly_otp',
//                     'templateData' => [
//                         'body' => [
//                             'placeholders' => [$otpCode],
//                         ],
//                         'buttons' => [
//                             [
//                                 'type' => 'URL', // On passe de 'URL' à 'OTP'
//                                 'index' => '0',
//                                 'parameter' => $otpCode
//                             ]
//                         ],
//                     ],
//                     'language' => 'fr', // Replacé ici à l'intérieur de content
//                 ],
//             ],
//         ],
//     ]);

//     if ($response->successful()) {
//         Log::info('InfobipService: OTP WhatsApp envoyé avec succès à ' . $phoneNumber);
//         return true;
//     }

//     Log::error('InfobipService: échec envoi OTP WhatsApp', [
//         'phone'  => $phoneNumber,
//         'status' => $response->status(),
//         'error'  => $response->json(),
//     ]);

//     return false;
// }

//     public static function sendOtpWhatsApp(string $phoneNumber, string $otpCode): bool
// {
//     $baseUrl = config('infobip.base_url');
//     $apiKey  = config('infobip.api_key');
//     $sender  = config('infobip.sender');

//     if (empty($baseUrl) || empty($apiKey) || empty($sender)) {
//         Log::warning('InfobipService: configuration manquante (base_url, api_key ou sender vide).');
//         return false;
//     }

//     $response = Http::withHeaders([
//         'Authorization' => $apiKey,
//         'Content-Type'  => 'application/json',
//         'Accept'        => 'application/json',
//     ])->post("https://{$baseUrl}/whatsapp/1/message/template", [
//         'messages' => [
//             [
//                 'from'     => $sender,
//                 'to'       => $phoneNumber,
//                 'language' => 'fr', // Placé correctement à la racine du message
//                 'content'  => [
//                     'templateName' => 'soutraly_otp',
//                     'templateData' => [
//                         'body' => [
//                             'placeholders' => [$otpCode],
//                         ],
//                         'buttons' => [
//                             [
//                                 'type' => 'URL',
//                                 'parameter' => $otpCode // Injecte le code pour le bouton "Copier le code"
//                             ]
//                         ],
//                     ],
//                 ],
//             ],
//         ],
//     ]);

//     if ($response->successful()) {
//         Log::info('InfobipService: OTP WhatsApp envoyé avec succès à ' . $phoneNumber);
//         return true;
//     }

//     Log::error('InfobipService: échec envoi OTP WhatsApp', [
//         'phone'  => $phoneNumber,
//         'status' => $response->status(),
//         'error'  => $response->json(),
//     ]);

//     return false;
// }
    // public static function sendOtpWhatsApp(string $phoneNumber, string $otpCode): bool
    // {
    //     $baseUrl = config('infobip.base_url');
    //     $apiKey  = config('infobip.api_key');
    //     $sender  = config('infobip.sender');

    //     if (empty($baseUrl) || empty($apiKey) || empty($sender)) {
    //         Log::warning('InfobipService: configuration manquante (base_url, api_key ou sender vide).');
    //         return false;
    //     }

    //     $response = Http::withHeaders([
    //         'Authorization' => $apiKey,
    //         'Content-Type'  => 'application/json',
    //         'Accept'        => 'application/json',
    //     ])->post("https://{$baseUrl}/whatsapp/1/message/template", [
    //         'messages' => [
    //             [
    //                 'from'    => $sender,
    //                 'to'      => $phoneNumber,
    //                 'content' => [
    //                     'templateName' => 'soutraly_otp',
    //                     'templateData' => [
    //                         'body' => [
    //                             'placeholders' => [$otpCode],
    //                         ],
    //                     ],
    //                     'language' => 'fr',
    //                 ],
    //             ],
    //         ],
    //     ]);

    //     if ($response->successful()) {
    //         Log::info('InfobipService: OTP WhatsApp envoyé avec succès à ' . $phoneNumber);
    //         return true;
    //     }

    //     Log::error('InfobipService: échec envoi OTP WhatsApp', [
    //         'phone'  => $phoneNumber,
    //         'status' => $response->status(),
    //         'error'  => $response->json(),
    //     ]);

    //     return false;
    // }

    // public static function sendOtpWhatsApp(string $phoneNumber, string $otpCode): bool
    // {
    //     // Nettoie le numéro pour ne garder QUE les chiffres
    //     $phoneNumber = preg_replace('/[^0-9]/', '', $phoneNumber);

    //     // Si le numéro commence par 07, 05 ou 01 sans l'indicatif pays, on ajoute le 225
    //     if (strlen($phoneNumber) == 10 && (str_starts_with($phoneNumber, '07') || str_starts_with($phoneNumber, '05') || str_starts_with($phoneNumber, '01'))) {
    //         $phoneNumber = '225' . $phoneNumber;
    //     }

    //     $baseUrl = config('infobip.base_url');
    //     $apiKey  = config('infobip.api_key');
    //     $sender  = config('infobip.sender');

    //     if (empty($baseUrl) || empty($apiKey) || empty($sender)) {
    //         Log::warning('InfobipService: configuration manquante (base_url, api_key ou sender vide).');
    //         return false;
    //     }

    //     // Lien vers le logo de ton application (Obligatoire pour remplir la partie MEDIA du template)
    //     // Tu peux remplacer ce lien par ton propre logo public si nécessaire
    //     //$logoUrl = "https://images.unsplash.com/photo-1546410531-bb4caa6b424d?w=500";
    //     $logoUrl = "https://images.unsplash.com/photo-1563986768609-322da13575f3?auto=format&fit=crop&w=500&q=80";


    //     $response = Http::withHeaders([
    //         'Authorization' => $apiKey,
    //         'Content-Type'  => 'application/json',
    //         'Accept'        => 'application/json',
    //     ])->post("https://{$baseUrl}/whatsapp/1/message/template", [
    //         'messages' => [
    //             [
    //                 'from'    => $sender,
    //                 'to'      => $phoneNumber,
    //                 'content' => [
    //                     'templateName' => 'otpauthen1',
    //                     'templateData' => [
    //                         // 1. On gère l'en-tête Média qui manquait (Ici une image)
    //                         // 'header' => [
    //                         //     'type' => 'IMAGE',
    //                         //     'mediaUrl' => $logoUrl
    //                         // ],
    //                         'header' => [
    //                             'type' => 'DOCUMENT', // On passe de IMAGE à DOCUMENT
    //                             'mediaUrl' => 'https://www.w3.org/WAI/ER/tests/xhtml/testfiles/resources/pdf/dummy.pdf', // Un PDF de test valide
    //                             'filename' => 'Verification.pdf' // Optionnel mais recommandé pour les documents
    //                         ],
    //                         // 2. On garde ton code OTP pour le texte principal
    //                         'body' => [
    //                             'placeholders' => [$otpCode],
    //                         ],
    //                     ],
    //                     'language' => 'fr',
    //                 ],
    //             ],
    //         ],
    //     ]);

    //     if ($response->successful()) {
    //         Log::info('InfobipService: OTP WhatsApp envoyé avec succès à ' . $phoneNumber);
    //         return true;
    //     }

    //     Log::error('InfobipService: échec envoi OTP WhatsApp', [
    //         'phone'  => $phoneNumber,
    //         'status' => $response->status(),
    //         'error'  => $response->json(),
    //     ]);

    //     return false;
    // }
}
