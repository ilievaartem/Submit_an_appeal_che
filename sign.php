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
        $region = post('region', 'Чернівецька обл.');
        $district = post('district', 'Чернівецький р-н');
        $location = post('location', 'м. Чернівці');
        $street = post('street', 'вул. Головна');
        $house = post('house', '1');

        if (empty($recipient) || empty($name) || empty($email) || empty($text) || 
            empty($region) || empty($district) || empty($location) || empty($street) || empty($house)) {
            return ['#tokenArea' => '<pre>Заповніть усі обов’язкові поля!</pre>'];
        }

        $customFullAddress = "$location, $street, $house";

        $requestId = (string) Str::uuid();

        $combinedData = $recipient . $name . $email . $text . $region . $district . $location . $street . $house;
        $hashBinary = hash('sha256', $combinedData, true);
        $hashBase64 = base64_encode($hashBinary);

        if (strlen(base64_decode($hashBase64)) !== 32) {
            throw new Exception('Хеш має бути 32 байти (SHA-256). Зараз: ' . strlen(base64_decode($hashBase64)));
        }

        $date = Carbon::now()->format('Y-m-d');
        $fileName = $date . '_' . $recipient . '_' . $requestId . '.txt';

        $tempFolder = storage_path('app/diia_temp/' . $requestId);
        if (!File::exists($tempFolder)) {
            File::makeDirectory($tempFolder, 0755, true);
        }

        $normalize = fn($value) => json_decode('"' . $value . '"', true, 512, JSON_UNESCAPED_UNICODE) ?: $value;

        $normalizedData = [
            'hash' => $hashBase64,
            'filename' => $fileName,
            'recipient' => $recipient,
            'name' => $normalize($name),
            'email' => $email,
            'text' => $normalize($text),
            'region' => $normalize($region),
            'district' => $normalize($district),
            'location' => $normalize($location),
            'street' => $normalize($street),
            'house' => $normalize($house),
            'status' => 'pending'
        ];

        File::put($tempFolder . '/data.json', json_encode($normalizedData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $diiaHost = 'https://api2s.diia.gov.ua';
        $acquirerToken = 'bukoda_test_token_sgk502';
        $authAcquireToken = 'YWNxdWlyZXJfMTE1NDpidWtvZGFfdGVzdF90b2tlbl9zZ2s1MDI=';

        if (Session::has('diia_offer_id') && Session::has('diia_branch_id') && Session::has('diia_token')) {
            $token = Session::get('diia_token');
            $branchId = Session::get('diia_branch_id');
            $offerId = Session::get('diia_offer_id');

            try {
                Http::withHeaders([
                    'Authorization' => "Bearer $token",
                ])->delete("$diiaHost/api/v1/acquirers/branch/$branchId/offer/$offerId");
            } catch (\Exception $e) {
                Log::warning("Не вдалося видалити offer $offerId: " . $e->getMessage());
            }

            // 2. Очистити старі значення сесії
            Session::forget(['diia_offer_id', 'diia_branch_id', 'diia_token']);
        }

        // 1. Авторизація
        $auth = Http::withHeaders([
            'accept' => 'application/json',
            'Authorization' => 'Basic ' . $authAcquireToken,
        ])->get("$diiaHost/api/v1/auth/acquirer/$acquirerToken");

        if (!$auth->successful()) {
            Log::error('Authorization failed', [
                'status' => $auth->status(),
                'response' => $auth->body()
            ]);
            throw new Exception('Авторизація: ' . $auth->body());
        }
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
                "customFullAddress" => $customFullAddress,
                "name" => "Департамент $recipient",
                "email" => $email,
                "region" => $region,
                "district" => $district,
                "location" => $location,
                "street" => $street,
                "house" => $house,
                "deliveryTypes" => ["api"],
                "offerRequestType" => "dynamic",
                "scopes" => [
                    "diiaId" => ["hashedFilesSigning"]
                ]
            ]);

            if (!$branch->successful()) {
                Log::error('Branch creation failed', [
                    'status' => $branch->status(),
                    'response' => $branch->body(),
                    'request' => [
                        "customFullName" => "Департамент $recipient",
                        "customFullAddress" => $customFullAddress,
                        "name" => "Департамент $recipient",
                        "email" => $email,
                        "region" => $region,
                        "district" => $district,
                        "location" => $location,
                        "street" => $street,
                        "house" => $house,
                        "deliveryTypes" => ["api"],
                        "offerRequestType" => "dynamic",
                        "scopes" => ["diiaId" => ["hashedFilesSigning"]]
                    ]
                ]);
                throw new Exception('Створення branch: ' . $branch->body());
            }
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

            if (!$offer->successful()) {
                Log::error('Offer creation failed', [
                    'status' => $offer->status(),
                    'response' => $offer->body()
                ]);
                throw new Exception('Створення offer: ' . $offer->body());
            }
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
            //"returnLink" => "https://digital.bukoda.gov.ua",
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

        if (!$deeplink->successful()) {
            Log::error('Deeplink creation failed', [
                'status' => $deeplink->status(),
                'response' => $deeplink->body()
            ]);
            throw new Exception('Створення deeplink: ' . $deeplink->body());
        }

        Session::put('diia_request_id', $uuid);

        $link = $deeplink->json()['deeplink'];
        $qr = "https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=" . urlencode($link);

        return [
            '#tokenArea' => "
              <div style='margin: 1rem 1rem;'>Зчитайте QR-код сканером у застосунку Дія й підтвердьте запит на підписання документа</div>
              <div style='margin: 1rem 1rem;' >
                <img src=\"$qr\" alt=\"QR для Дії\" />
              </div>
              <div id='timerArea' style='margin: 1rem 1rem; font-weight: bold; color: #333'>Залишилось часу: 03:00</div>
              <div id='expiredArea' style='display: none; margin: 1rem 1rem; color: red'>
                QR-код застарілий. 
                <!-- <button onclick='location.reload()'>Оновити QR</button> -->
              </div>

              <script>
                (function() {
                  const timerArea = document.getElementById('timerArea'),
                        expiredArea = document.getElementById('expiredArea'),
                        expireInSeconds = 180;
                  let remaining = expireInSeconds;

                  const formatTime = sec => {
                    const m = String(Math.floor(sec / 60)).padStart(2, '0');
                    const s = String(sec % 60).padStart(2, '0');
                    return m + ':' +  s;
                  };

                  const tick = () => {
                    if (remaining <= 0) {
                      timerArea.style.display = 'none';
                      expiredArea.style.display = 'block';
                      return;
                    }
                    timerArea.textContent = 'Залишилось часу: ' + formatTime(remaining);
                    remaining--;
                    setTimeout(tick, 1000); 
                  };

                  tick();
                })();
              </script>
            "
        ];

    } catch (Exception $e) {
        Log::error('Sign request error: ' . $e->getMessage(), ['exception' => $e]);
        return ['#tokenArea' => '<pre>' . $e->getMessage() . '</pre>'];
    }
}

function onCheckStatus() {
    $requestId = input('requestId');
    $diiaHost = 'https://api2s.diia.gov.ua';
    $token = Session::get('diia_token');
    $tempFolder = storage_path('app/diia_temp' . $requestId);

    try {
        $response = Http::withHeaders([
            'Authorization' => "Bearer $token",
            'accept' => 'application/json'
        ])->get("$diiaHost/api/v1/acquirers/offer-request/status?requestId=$requestId");

        if ($response->successful()) {
            $status = $response->json()['status'];
            Log::info('Status response:', ['requestId' => $requestId, 'status' => $status]);

            if (in_array($status, ['refuse', 'done', 'error']) && File::exists($tempFolder)) {
                deleteFolder($tempFolder);
            }

            if ($status === 'refuse' || $status === 'error') {
                Session::forget('diia_pending_' . $requestId);
            }

            return ['status' => $status];
        }
        Log::error('Status check failed', [
            'status' => $response->status(),
            'response' => $response->body()
        ]);
        return ['status' => 'error'];
    } catch (Exception $e) {
        Log::error('Status check error: ' . $e->getMessage(), ['exception' => $e]);
        return ['status' => 'error'];
    }
}
