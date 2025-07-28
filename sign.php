<?php
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\File;
use Carbon\Carbon;

function onSignRequest() {
    try {
        $recipient = post('recipient', '');
        $name = post('name', '');
        $email = post('email', '');
        $text = post('text', '');

        if (empty($recipient) || empty($name) || empty($email) || empty($text)) {
            return ['#tokenArea' => '<pre>Заповніть усі обов’язкові поля!</pre>'];
        }

        $requestId = (string) Str::uuid();

        $combinedData = $recipient . $name . $email . $text;
        $hashBinary = hash('sha256', $combinedData, true);
        $hashBase64 = base64_encode($hashBinary);

        if (strlen(base64_decode($hashBase64)) !== 32) {
            throw new Exception('Хеш має бути 32 байти (SHA-256). Зараз: ' . strlen(base64_decode($hashBase64)));
        }

        $date = Carbon::now()->format('Y-m-d');
        $fileName = $date . '_' . $recipient . '_' . $requestId . '.txt';

        $folder = storage_path('app/diia_original/' . $date . '_' . $recipient . '/' . $requestId);
        if (!File::exists($folder)) {
            File::makeDirectory($folder, 0755, true);
        }
        $originalPath = $folder . '/' . $fileName;
        File::put($originalPath, $text);

        Session::put('diia_hash', $hashBase64);
        Session::put('diia_filename', $fileName);
        Session::put('diia_original_path', $originalPath);
        Session::put('diia_request_id', $requestId);
        Session::put('diia_recipient', $recipient);
        Session::put('diia_name', $name);
        Session::put('diia_email', $email);
        Session::put('diia_text', $text);

        $diiaHost = 'https://api2s.diia.gov.ua';
        $acquirerToken = 'bukoda_test_token_sgk502';
        $authAcquireToken = 'YWNxdWlyZXJfMTE1NDpidWtvZGFfdGVzdF90b2tlbl9zZ2s1MDI=';

        // 1. Авторизація
        $auth = Http::withHeaders([
            'accept' => 'application/json',
            'Authorization' => 'Basic ' . $authAcquireToken,
        ])->get("$diiaHost/api/v1/auth/acquirer/$acquirerToken");

        if (!$auth->successful()) throw new Exception('Авторизація: ' . $auth->body());
        $token = $auth->json()['token'];
        Session::put('diia_token', $token);

        // 2. Branch (динамічний отримувач)
        $branchId = Session::get('diia_branch_id');
        if (!$branchId) {
            $branch = Http::withHeaders([
                'Authorization' => "Bearer $token",
                'Content-Type' => 'application/json'
            ])->post("$diiaHost/api/v2/acquirers/branch", [
                "customFullName" => "Департамент $recipient",
                "customFullAddress" => "м. Чернівці",
                "name" => "Департамент $recipient",
                "email" => $email,
                "region" => "Чернівецька обл.",
                "deliveryTypes" => ["api"],
                "offerRequestType" => "dynamic",
                "scopes" => ["diiaId" => ["hashedFilesSigning"]]
            ]);

            if (!$branch->successful()) throw new Exception('Створення branch: ' . $branch->body());
            $branchId = $branch->json()['_id'];
            Session::put('diia_branch_id', $branchId);
        }

        // 3. Offer
        $offerId = Session::get('diia_offer_id');
        if (!$offerId) {
            $offer = Http::withHeaders([
                'Authorization' => "Bearer $token",
                'Content-Type' => 'application/json'
            ])->post("$diiaHost/api/v1/acquirers/branch/$branchId/offer", [
                "name" => "Звернення до $recipient",
                "scopes" => ["diiaId" => ["hashedFilesSigning"]]
            ]);

            if (!$offer->successful()) throw new Exception('Створення offer: ' . $offer->body());
            $offerId = $offer->json()['_id'];
            Session::put('diia_offer_id', $offerId);
        }

        // 4. Offer Request (deeplink)
        $uuid = $requestId;
        $deeplink = Http::withHeaders([
            'Authorization' => "Bearer $token",
            'Content-Type' => 'application/json'
        ])->post("$diiaHost/api/v2/acquirers/branch/$branchId/offer-request/dynamic", [
            "offerId" => $offerId,
            "returnLink" => "https://digital.bukoda.gov.ua",
            "requestId" => $uuid,
            "signAlgo" => "DSTU",
            "signType" => 16,
            "noSigningTime" => true,
            "noContentTimestamp" => false,
            "data" => [
                "hashedFilesSigning" => [
                    "hashedFiles" => [
                        [
                            "fileName" => $fileName,
                            "fileHash" => $hashBase64
                        ]
                    ]
                ]
            ]
        ]);

        Log::info('Deeplink response:', $deeplink->json());

        if (!$deeplink->successful()) throw new Exception('Створення deeplink: ' . $deeplink->body());

        Session::put('diia_request_id', $uuid);

        $link = $deeplink->json()['deeplink'];
        $qr = "https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=" . urlencode($link);

        $scriptTag = "
            <script>
              function checkStatus() {
                $.request('onCheckStatus', {
                  data: {requestId: '$uuid'},
                  success: function(data) {
                    if(data.status === 'done') {
                      $('#statusArea').html('<div class=\"alert alert-success\">Документ успішно підписано!</div>');
                      clearInterval(statusInterval);
                    } else if(data.status === 'refuse') {
                      $('#statusArea').html('<div class=\"alert alert-danger\">Користувач відмовився підписувати</div>');
                      clearInterval(statusInterval);
                    } else if(data.status === 'error') {
                      $('#statusArea').html('<div class=\"alert alert-warning\">Сталася помилка при перевірці статусу</div>');
                      clearInterval(statusInterval);
                    }
                  }
                });
              }
              var statusInterval = setInterval(checkStatus, 5000);
            </script>
        ";

        return [
            '#tokenArea' => "<pre>Deeplink: $link</pre><img src=\"$qr\" alt=\"QR для Дії\" />",
            '#statusScript' => $scriptTag
        ];

    } catch (Exception $e) {
        return ['#tokenArea' => '<pre>' . $e->getMessage() . '</pre>'];
    }
}

function onCheckStatus() {
    $requestId = input('requestId');
    $diiaHost = 'https://api2s.diia.gov.ua';
    $token = Session::get('diia_token');

    try {
        $response = Http::withHeaders([
            'Authorization' => "Bearer $token",
            'accept' => 'application/json'
        ])->get("$diiaHost/api/v1/acquirers/offer-request/status?requestId=$requestId");

        if ($response->successful()) {
            Log::info('Status response:', $response->json());
            return ['status' => $response->json()['status']];
        }
        return ['status' => 'error'];
    } catch (Exception $e) {
        Log::error('Status check error: ' . $e->getMessage());
        return ['status' => 'error'];
    }
}
