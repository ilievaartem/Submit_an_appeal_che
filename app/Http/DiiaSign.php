<?php namespace Backend\Controllers;

use Backend\Classes\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Session;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Illuminate\Support\Facades\Http;

class DiiaSign extends Controller
{
    private $diiaHost;
    private $acquirerToken;
    private $authAcquireToken;
    private $recaptchaSecret;

    public function __construct()
    {
        $this->diiaHost = env('DIIA_API_HOST');
        $this->acquirerToken = env('DIIA_ACQUIRER_TOKEN');
        $this->authAcquireToken = env('DIIA_AUTH_TOKEN');
        $this->recaptchaSecret = env('RECAPTCHA_SECRET_KEY');
    }

    private function deleteFolder($path)
    {
        if (!file_exists($path)) {
            return false;
        }

        try {
            $files = glob($path . '/*', GLOB_MARK);
            foreach ($files as $file) {
                if (is_dir($file)) {
                    $this->deleteFolder($file);
                } else {
                    if (!unlink($file)) {
                        \Log::warning("Не вдалося видалити файл: $file");
                    }
                }
            }
            if (!rmdir($path)) {
                \Log::warning("Не вдалося видалити папку: $path");
                return false;
            }
            \Log::info("Папка успішно видалена: $path");
            return true;
        } catch (\Exception $e) {
            \Log::error("Помилка при видаленні папки $path: " . $e->getMessage());
            return false;
        }
    }

    private function verifyRecaptcha($recaptchaResponse)
    {
        $response = Http::asForm()->post('https://www.google.com/recaptcha/api/siteverify', [
            'secret' => $this->recaptchaSecret,
            'response' => $recaptchaResponse,
            'remoteip' => request()->ip(),
        ]);

        $result = $response->json();

        if (!$result['success']) {
            Log::warning('reCAPTCHA verification failed', ['errors' => $result['error-codes'] ?? []]);
            return false;
        }

        return true;
    }

    public function onReceiveSignedDocument()
    {
        try {
            Log::info('Diia request received', [
                'headers' => request()->headers->all(),
                'body' => request()->all(),
                'raw_body' => file_get_contents('php://input')
            ]);

            $requestId = request()->header('X-Document-Request-Trace-Id');
            if (!$requestId) {
                return response()->json(['success' => false, 'error' => 'Missing requestId'], 400);
            }

            $encodedData = request()->input('encodeData');
            if (!$encodedData) {
                return response()->json(['success' => false, 'error' => 'Missing encodeData'], 400);
            }

            $signedData = json_decode(base64_decode($encodedData), true);
            if (!$signedData || !isset($signedData['signedItems'][0]['signature'])) {
                return response()->json(['success' => false, 'error' => 'Invalid encodeData format'], 400);
            }

            $signature = $signedData['signedItems'][0]['signature'];

            $tempFolder = storage_path('app/diia_temp/' . $requestId);
            $dataFile = $tempFolder . '/data.json';

            if (!File::exists($dataFile)) {
                return response()->json(['success' => false, 'error' => 'No temp data found for this request'], 404);
            }

            $pendingData = json_decode(File::get($dataFile), true);
            if ($pendingData['status'] !== 'pending') {
                return response()->json(['success' => false, 'error' => 'Invalid status'], 400);
            }

            $p7sPath = $tempFolder . '/signed_temp.p7s';
            File::put($p7sPath, base64_decode($signature));

            $certPath = $tempFolder . '/cert.pem';
            $process = new Process([
                'C:\Apache24\bin\openssl.exe', 'pkcs7', '-inform', 'DER', '-in', $p7sPath,
                '-print_certs', '-out', $certPath
            ]);
            $process->run();

            if (!$process->isSuccessful()) {
                Log::error('OpenSSL error: ' . $process->getErrorOutput());
                return response()->json(['success' => false, 'error' => 'Не вдалося витягти сертифікат'], 500);
            }

            $certData = file_get_contents($certPath);
            $certInfo = openssl_x509_parse($certData);
            $cn = $certInfo['subject']['CN'] ?? null;

            if (!$cn) {
                Log::warning("CN не знайдено у сертифікаті.");
                return response()->json(['success' => false, 'error' => 'Не знайдено ПІБ в сертифікаті'], 400);
            }

            $normalize = function ($value) {
                $value = json_decode('"' . $value . '"', true, 512, JSON_UNESCAPED_UNICODE) ?: $value;
                return mb_strtolower(trim(preg_replace('/\s+/', '', $value)), 'UTF-8');
            };

            $nameFromUser = $normalize($pendingData['name']);
            $nameFromCert = $normalize($cn);

            Log::info("CN з підпису: $nameFromCert, ПІБ користувача: $nameFromUser");

            if ($nameFromCert !== $nameFromUser) {
                Log::warning("ПІБ з підпису не збігається з введеним: $nameFromUser != $nameFromCert");
                return response()->json([
                    'success' => false,
                    'error' => 'ПІБ у підписі не збігається з тим, що введено у формі'
                ], 403);
            }

            $recipient = $pendingData['recipient'];
            $date = Carbon::now()->format('Y-m-d');
            $signedFolder = storage_path('app/diia_signed/' . $date . '_' . $recipient . '/' . $requestId);

            File::makeDirectory($signedFolder, 0755, true);

            File::put($signedFolder . '/' . $pendingData['filename'], $pendingData['text']);
            File::put($signedFolder . '/user_data.json', json_encode([
                'name' => $pendingData['name'],
                'email' => $pendingData['email'],
                'recipient' => $pendingData['recipient'],
                'district' => $pendingData['district'],
                'location' => $pendingData['location'],
                'street' => $pendingData['street'],
                'house' => $pendingData['house'],
                'subject_cn' => $cn,
                'response_method' => $pendingData['response_method'] ?? 'email',
                'response_phone' => $pendingData['response_phone'] ?? ''
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            File::put($signedFolder . '/signed.p7s', base64_decode($signature));

            $pendingData['status'] = 'done';
            File::put($dataFile, json_encode($pendingData, JSON_PRETTY_PRINT));

            $tempFolder = storage_path('app/diia_temp/' . $requestId);
            $this->deleteFolder($tempFolder);

            return response()->json(['success' => true], 200);

        } catch (\Exception $e) {
            Log::error("Diia error: " . $e->getMessage(), ['exception' => $e]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function onSignRequest()
    {
        try {
            $recipient = post('choice', '');
            $name = post('name', '');
            $email = post('email', '');
            $text = post('text', '');
            $district = post('area', '');
            $location = post('locality', '');
            $street = post('street', '');
            $house = post('postal', '');
            $responseMethod = post('response-method', 'email');
            $responsePhone = post('response-phone', '');

            if (strlen(trim($district)) < 4) {
                return ['#tokenArea' => '<pre>Район має містити щонайменше 4 символи!</pre>'];
            }

            if (empty($recipient) || empty($name) || empty($email) || empty($text) || 
                empty($district) || empty($location) || empty($street) || empty($house)) {
                return ['#tokenArea' => '<pre>Заповніть усі обов’язкові поля!</pre>'];
            }

            $customFullAddress = "$location, $street, $house";

            $requestId = (string) Str::uuid();

            $combinedData = $recipient . $name . $email . $text . $district . $location . $street . $house;
            $hashBinary = hash('sha256', $combinedData, true);
            $hashBase64 = base64_encode($hashBinary);

            if (strlen(base64_decode($hashBase64)) !== 32) {
                throw new \Exception('Хеш має бути 32 байти (SHA-256). Зараз: ' . strlen(base64_decode($hashBase64)));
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
                'district' => $normalize($district),
                'location' => $normalize($location),
                'street' => $normalize($street),
                'house' => $normalize($house),
                'region' => 'Чернівецька область', 
                'response_method' => $responseMethod,
                'response_phone' => $responsePhone,
                'status' => 'pending'
            ];

            File::put($tempFolder . '/data.json', json_encode($normalizedData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            $diiaHost = $this->diiaHost;
            $acquirerToken = $this->acquirerToken;
            $authAcquireToken = $this->authAcquireToken;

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
                throw new \Exception('Авторизація: ' . $auth->body());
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
                            "district" => $district,
                            "location" => $location,
                            "street" => $street,
                            "house" => $house,
                            "deliveryTypes" => ["api"],
                            "offerRequestType" => "dynamic",
                            "scopes" => ["diiaId" => ["hashedFilesSigning"]]
                        ]
                    ]);
                    throw new \Exception('Створення branch: ' . $branch->body());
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
                    throw new \Exception('Створення offer: ' . $offer->body());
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
                throw new \Exception('Створення deeplink: ' . $deeplink->body());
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

        } catch (\Exception $e) {
            Log::error('Sign request error: ' . $e->getMessage(), ['exception' => $e]);
            return ['#tokenArea' => '<pre>' . $e->getMessage() . '</pre>'];
        }
    }
    
    public function onCheckStatus()
    {
        $requestId = input('requestId', Session::get('diia_request_id'));
        $diiaHost = $this->diiaHost;
        $token = Session::get('diia_token');
        $tempFolder = storage_path('app/diia_temp/' . $requestId);

        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer $token",
                'accept' => 'application/json'
            ])->get("$diiaHost/api/v1/acquirers/offer-request/status?requestId=$requestId");

            if ($response->successful()) {
                $status = $response->json()['status'];
                Log::info('Status response:', ['requestId' => $requestId, 'status' => $status]);

                if (in_array($status, ['refuse', 'done', 'error']) && File::exists($tempFolder)) {
                    $this->deleteFolder($tempFolder);
                }

                if ($status === 'done') {
                    Session::forget(['diia_token', 'diia_branch_id', 'diia_offer_id', 'diia_request_id']);
                } elseif ($status === 'refuse' || $status === 'error') {
                    Session::forget('diia_pending_' . $requestId);
                }

                return ['status' => $status];
            }
            Log::error('Status check failed', [
                'status' => $response->status(),
                'response' => $response->body()
            ]);
            return ['status' => 'error'];
        } catch (\Exception $e) {
            Log::error('Status check error: ' . $e->getMessage(), ['exception' => $e]);
            return ['status' => 'error'];
        }
    }

    public function onSubmitWrittenRequest()
    {
        try {
            $recipient = post('choice');
            $responseMethod = post('response-method', '');
            $consent = post('consent', '');
            $recaptchaResponse = post('g-recaptcha-response', '');
            $responseEmail = post('response-email', '');
            $responseArea = post('response-area', '');
            $responseLocality = post('response-locality', '');
            $responseStreet = post('response-street', '');
            $responsePostal = post('response-postal', '');
            $responsePhone = post('response-phone', '');

            $recipient = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($recipient));

            $date = \Carbon\Carbon::now()->format('Ymd');
            $random = \Str::random(6);
            $basePath = storage_path("app/submit_appeal/dep_{$recipient}_{$date}/submit_{$random}");

            \File::makeDirectory($basePath, 0775, true, true);

            $fileMetadata = [];
            foreach ($files as $file) {
                if ($file && $file->isValid()) {
                    $fileName = $file->getClientOriginalName();
                    $file->move($basePath, $fileName);
                    $fileMetadata[] = [
                        'name' => $fileName,
                        'size' => number_format($file->getSize() / 1024, 2) . ' Кб',
                        'type' => $file->getMimeType(),
                    ];
                }
            }

            $normalize = fn($value) => json_decode('"' . $value . '"', true, 512, JSON_UNESCAPED_UNICODE) ?: $value;

            $metadata = [
                'recipient' => $normalize($recipient),
                'response_method' => $normalize($responseMethod),
                'response_email' => $responseMethod === 'email' ? $normalize($responseEmail) : '',
                'response_area' => $responseMethod === 'mail' ? $normalize($responseArea) : '',
                'response_locality' => $responseMethod === 'mail' ? $normalize($responseLocality) : '',
                'response_street' => $responseMethod === 'mail' ? $normalize($responseStreet) : '',
                'response_postal' => $responseMethod === 'mail' ? $normalize($responsePostal) : '',
                'response_phone' => $responseMethod === 'phone' ? $normalize($responsePhone) : '',
                'consent' => $normalize($consent),
                'created_at' => \Carbon\Carbon::now()->toIso8601String(),
            ];

            \File::put($basePath . '/form_data.json', json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            \Log::info('Written appeal submitted successfully', [
                'folder' => $basePath,
                'metadata' => $metadata,
            ]);

            return [
                'success' => true,
                'message' => 'Звернення успішно збережене.',
                '#tokenArea' => '<div style="margin: 1rem 1rem; color: green;">Звернення успішно відправлено!</div>',
            ];
        } catch (\Exception $e) {
            \Log::error('Помилка при збереженні письмового звернення: ' . $e->getMessage(), ['exception' => $e]);
            return [
                'success' => false,
                'error' => $e->getMessage(),
                '#tokenArea' => '<pre>Помилка: ' . $e->getMessage() . '</pre>',
            ];
        }
    }
}