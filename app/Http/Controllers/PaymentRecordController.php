<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\Gateways\Library\Payer;
use Modules\Gateways\Library\Payment as PaymentInfo;
use Modules\Gateways\Library\Receiver;
use Modules\Gateways\Traits\Payment;
use Modules\TripManagement\Service\Interfaces\TripRequestServiceInterface;

class PaymentRecordController extends Controller
{
    use Payment;
    protected $tripRequestService;

    public function __construct( TripRequestServiceInterface $tripRequestService )
    {
        $this->tripRequestService = $tripRequestService;
    }

    public function index(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'trip_request_id' => 'required',
            'payment_method' => 'required|in:ssl_commerz,wallet,cash,stripe,paypal,razor_pay,paystack,senang_pay,paymob_accept,flutterwave,paytm,paytabs,liqpay,mercadopago,bkash,fatoorah,xendit,amazon_pay,iyzi_pay,hyper_pay,foloosi,ccavenue,pvit,moncash,thawani,tap,viva_wallet,hubtel,maxicash,esewa,swish,momo,payfast,worldpay,sixcash,""ssl_commerz,stripe,paypal,razor_pay,paystack,senang_pay,paymob_accept,flutterwave,paytm,paytabs,liqpay,mercadopago,bkash,fatoorah,xendit,amazon_pay,iyzi_pay,hyper_pay,foloosi,ccavenue,pvit,moncash,thawani,tap,viva_wallet,hubtel,maxicash,esewa,swish,momo,payfast,worldpay,sixcash'
        ]);
        if ($validator->fails()) {

            return response()->json(errorProcessor($validator), 400);
        }

        $trip = $this->tripRequestService->findOne(id: $request->trip_request_id,relations: ['customer', 'driver']);
        if (!$trip) {
            return response()->json(['message' => 'trip id not valid'], 403);
        }
        $customer = $trip->customer;

        $payer = new Payer(
            name: $customer?->first_name,
            email: $customer->email,
            phone: $customer->phone,
            address: '');

        $businessLogo = dynamicStorage('storage/app/public/business') . '/' . businessConfig('header_logo')?->value ?? '';
        $businessName = businessConfig('business_name')?->value;

        $additionalData = [
            'business_name' => $businessName,
            'business_logo' => $businessLogo
        ];

        //hook is look for a autoloaded function to perform action after payment
        $paymentInfo = new PaymentInfo(
            hook: 'tripRequestUpdate',
            currencyCode: businessConfig('currency_code')?->value ?? 'USD',
            paymentMethod: $request->payment_method,
            paymentPlatform: 'mono',
            payerId: $customer->id,
            receiverId: '100',
            additionalData: $additionalData,
            paymentAmount: $trip->paid_fare,
            externalRedirectLink: null,
            attribute: 'order',
            attributeId: $request->trip_request_id
        );
        $receiver_info = new Receiver('receiver_name','example.png');

        $redirect_link = $this->generate_link($payer, $paymentInfo, $receiver_info);

        return redirect($redirect_link);
    }

    public function success()
    {
        return $this->renderAppRedirectPage(
            title: 'Paiement réussi',
            message: 'Le paiement a été validé. Vous allez être redirigé vers l’application.',
            deepLink: 'soutralyvtc://payment-success'
        );
    }

    public function fail()
    {
        return $this->renderAppRedirectPage(
            title: 'Paiement échoué',
            message: 'Le paiement a échoué. Vous allez être redirigé vers l’application.',
            deepLink: 'soutralyvtc://payment-error'
        );
    }

    public function cancel()
    {
        return $this->renderAppRedirectPage(
            title: 'Paiement annulé',
            message: 'Le paiement a été annulé. Vous allez être redirigé vers l’application.',
            deepLink: 'soutralyvtc://payment-error'
        );
    }

    public function gatewayInactive()
    {
        return $this->renderAppRedirectPage(
            title: 'Passerelle inactive',
            message: 'Le service de paiement est indisponible pour le moment.',
            deepLink: 'soutralyvtc://payment-error'
        );
    }

    private function renderAppRedirectPage(string $title, string $message, string $deepLink)
    {
        $html = '<!DOCTYPE html>'
            . '<html lang="fr">'
            . '<head>'
            . '<meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . e($title) . '</title>'
            . '<style>'
            . 'body{font-family:Arial,sans-serif;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0;background:#f5f7fb;color:#17324d;}'
            . '.card{max-width:520px;padding:28px 24px;background:#fff;border-radius:18px;box-shadow:0 10px 30px rgba(0,0,0,.08);text-align:center;}'
            . 'h1{margin:0 0 12px;font-size:24px;}p{margin:0 0 18px;line-height:1.55;}a{display:inline-block;padding:12px 18px;border-radius:12px;background:#00a08d;color:#fff;text-decoration:none;font-weight:700;}'
            . '</style>'
            . '</head>'
            . '<body>'
            . '<div class="card">'
            . '<h1>' . e($title) . '</h1>'
            . '<p>' . e($message) . '</p>'
            . '<p><a href="' . e($deepLink) . '">Ouvrir l’application</a></p>'
            . '</div>'
            . '<script>'
            . 'setTimeout(function(){window.location.href=' . json_encode($deepLink) . ';}, 300);'
            . '</script>'
            . '</body></html>';

        return response($html, 200)->header('Content-Type', 'text/html; charset=UTF-8');
    }

}
