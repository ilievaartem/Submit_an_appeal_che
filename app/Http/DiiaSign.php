<?php namespace Backend\Controllers;

use Backend\Classes\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Session;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Illuminate\Support\Facades\Http;
use Mail;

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

    public function onSignRequest()
    {
        $recaptchaResponse = post('g-recaptcha-response', '');
        if ($recaptchaResponse) {
            \Log::warning('reCAPTCHA response received for electronic appeal, ignoring');
        }
        \Log::info('onSignRequest called', ['input' => post()]);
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
            $isElectronic = post('is_electronic') == '1';

            if (strlen(trim($district)) < 4) {
                return ['#tokenArea' => '<pre>Район має містити щонайменше 4 символи!</pre>'];
            }

            if (empty($recipient) || empty($name) || empty($text) || 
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

            $branchDistrict = 'Чернівецький район';
            $branchLocation = 'м. Чернівці';
            $branchStreet = 'вул. Грушевського';
            $branchHouse = '1';
            $branchCustomFullAddress = "$branchLocation, $branchStreet, $branchHouse";
            $branchEmail = 'office@digital.bukoda.gov.ua'; 
            $departmentEmails = [
                'apparat' => 'apparat@digital.bukoda.gov.ua',
                'dep-agro' => 'agro@digital.bukoda.gov.ua',
                'dep-road' => 'road@digital.bukoda.gov.ua',
                'dep-eco' => 'eco@digital.bukoda.gov.ua',
                'dep-culture' => 'culture@digital.bukoda.gov.ua',
                'dep-safety' => 'safety@digital.bukoda.gov.ua',
                'dep-int' => 'int@digital.bukoda.gov.ua',
                'dep-edu' => 'edu@digital.bukoda.gov.ua',
                'dep-health' => 'health@digital.bukoda.gov.ua',
                'dep-energy' => 'energy@digital.bukoda.gov.ua',
                'dep-social' => 'social@digital.bukoda.gov.ua',
                'dep-fin' => 'fin@digital.bukoda.gov.ua',
                'state-arch' => 'archive@digital.bukoda.gov.ua',
                'child-service' => 'child@digital.bukoda.gov.ua',
                'dep-digital' => 'digital@digital.bukoda.gov.ua',
                'dep-vet' => 'vet@digital.bukoda.gov.ua',
                'dep-build' => 'build@digital.bukoda.gov.ua',
                'dep-sport' => 'sport@digital.bukoda.gov.ua'
            ];
            $branchEmail = $departmentEmails[$recipient] ?? 'office@digital.bukoda.gov.ua';

            // 2. Branch (динамічний отримувач)
            $branchId = Session::get('diia_branch_id');
            if (!$branchId) {
                $branch = Http::withHeaders([
                    'Authorization' => "Bearer $token",
                    'Content-Type' => 'application/json'
                ])->post("$diiaHost/api/v2/acquirers/branch", [
                    "customFullName" => "Департамент $recipient",
                    "customFullAddress" => $branchCustomFullAddress,
                    "name" => "Департамент $recipient",
                    "email" => $branchEmail, 
                    "district" => $branchDistrict,
                    "location" => $branchLocation,
                    "street" => $branchStreet,
                    "house" => $branchHouse,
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
                            "customFullAddress" => $branchCustomFullAddress,
                            "name" => "Департамент $recipient",
                            "email" => $branchEmail,
                            "district" => $branchDistrict,
                            "location" => $branchLocation,
                            "street" => $branchStreet,
                            "house" => $branchHouse,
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
                'success' => true,
                'status' => 'pending',
                'requestId' => $uuid,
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
                                return m + ':' + s;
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
            return [
                'success' => false,
                'error' => $e->getMessage(),
                '#tokenArea' => '<pre>' . $e->getMessage() . '</pre>'
            ];
        }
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
                $pendingData['status'] = 'error';
                File::put($dataFile, json_encode($pendingData, JSON_PRETTY_PRINT));
                return response()->json(['success' => false, 'error' => 'Не вдалося витягти сертифікат'], 500);
            }

            $certData = file_get_contents($certPath);
            $certInfo = openssl_x509_parse($certData);
            $cn = $certInfo['subject']['CN'] ?? null;

            if (!$cn) {
                Log::warning("CN не знайдено у сертифікаті.");
                $pendingData['status'] = 'error';
                File::put($dataFile, json_encode($pendingData, JSON_PRETTY_PRINT));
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
                $pendingData['status'] = 'error';
                File::put($dataFile, json_encode($pendingData, JSON_PRETTY_PRINT));
                return response()->json([
                    'success' => false,
                    'error' => 'ПІБ у підписі не збігається з тим, що введено у формі'
                ], 403);
            }

            $recipient = $pendingData['recipient'];
            $date = Carbon::now()->format('Y-m-d');
            $signedFolder = storage_path('app/diia_signed/' . $recipient . '/' . $date . '/' . $requestId);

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

            Session::forget(['diia_offer_id', 'diia_branch_id', 'diia_token', 'diia_request_id']);

            if (!empty($pendingData['email'])) {
                try {
                    $result = Mail::raw("Ми отримали ваше повідомлення:\n ***\n" . $pendingData['text'] . "\n ***\nВідбувається обробка...", function($message) use ($pendingData) {
                        $message->to($pendingData['email']);
                        $message->subject('Дякуємо!');
                        $message->from('office@digital.bukoda.gov.ua', 'Digital Bukoda');
                    });
                    Log::info("Лист відправлено на {$pendingData['email']}", ['result' => $result]);
                } catch (\Exception $e) {
                    Log::error("Помилка при відправці листа: " . $e->getMessage(), ['exception' => $e]);
                }
            } else {
                Log::info("Email користувача порожній, підтверджувальний лист не відправлено.");
            }

            $departmentNames = [
                'apparat' => 'Апарат',
                'dep-agro' => 'Департамент агропромислового розвитку',
                'dep-road' => 'Департамент дорожнього господарства',
                'dep-eco' => 'Департамент економічної політики',
                'dep-culture' => 'Департамент з питань культури, національностей та релігій',
                'dep-safety' => 'Департамент з питань цивільного захисту',
                'dep-int' => 'Департамент міжнародного співробітництва',
                'dep-edu' => 'Департамент освіти і науки',
                'dep-health' => 'Департамент охорони здоров’я',
                'dep-energy' => 'Департамент житлово-комунального господарства та енергоефективності',
                'dep-social' => 'Департамент соціального захисту населення',
                'dep-fin' => 'Департамент фінансів',
                'state-arch' => 'Державний архів Чернівецької області',
                'child-service' => 'Служба у справах дітей',
                'dep-digital' => 'Управління з цифрового розвитку, цифрових трансформацій і цифровізації',
                'dep-vet' => 'Управління з питань ветеранської політики',
                'dep-build' => 'Управління капітального будівництва',
                'dep-sport' => 'Управління молоді та спорту'
            ];
            $fullRecipientName = $departmentNames[$recipient] ?? $recipient;

            $now = Carbon::now();
            $submitDate = $now->format('Y-m-d');
            $submitTime = $now->format('H:i:s');

            $adminMessage = <<<EOD
            Нове електронне звернення
            ----------------------------------------
            Дата: $submitDate,
            Час: $submitTime,\n
            Від кого: {$pendingData['name']},\n
            Email: {$pendingData['email']},\n
            Адреса: {$pendingData['district']}, {$pendingData['location']}, {$pendingData['street']}, {$pendingData['house']},\n
            Установа: $fullRecipientName,\n
            Метод відповіді: {$pendingData['response_method']},\n
            Телефон: {$pendingData['response_phone']}\n
            ----------------------------------------
            Текст звернення:
            {$pendingData['text']}\n
            ----------------------------------------
            Підписано Дією (CN: $cn)
            ----------------------------------------
            EOD;

            try {
                Mail::raw($adminMessage, function($message) use ($signedFolder, $pendingData) {
                    $message->to('office@digital.bukoda.gov.ua');
                    $message->subject('Нове електронне звернення (ID: ' . $requestId . ')');
                    $message->from('bukodagovernment@gmail.com', 'Bukoda Government');
                    if (File::exists($signedFolder . '/' . $pendingData['filename'])) {
                        $message->attach($signedFolder . '/' . $pendingData['filename']);
                    }
                    if (File::exists($signedFolder . '/user_data.json')) {
                        $message->attach($signedFolder . '/user_data.json');
                    }
                    if (File::exists($signedFolder . '/signed.p7s')) {
                        $message->attach($signedFolder . '/signed.p7s');
                    }
                });
                Log::info("Лист адміністратору відправлено для електронного звернення");
            } catch (\Exception $e) {
                Log::error("Помилка при відправці листа адміністратору: " . $e->getMessage(), ['exception' => $e]);
            }

            $this->deleteFolder($tempFolder);
            
            return response()->json([
                'success' => true,
                'status' => 'done',
                'message' => 'Документ успішно підписано та збережено.',
                'requestId' => $requestId
            ], 200);

        } catch (\Exception $e) {
            Log::error("Diia error: " . $e->getMessage(), ['exception' => $e]);
            $tempFolder = storage_path('app/diia_temp/' . $requestId);
            if (File::exists($tempFolder . '/data.json')) {
                $pendingData = json_decode(File::get($tempFolder . '/data.json'), true);
                $pendingData['status'] = 'error';
                File::put($tempFolder . '/data.json', json_encode($pendingData, JSON_PRETTY_PRINT));
            }
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function onCheckSignStatus()
    {
        $requestId = post('request_id');
        Log::info('onCheckSignStatus called', ['requestId' => $requestId]);
        if (!$requestId) {
            return [
                'success' => false,
                'error' => 'Missing request_id'
            ];
        }

        $signedFolderPath = storage_path('app/diia_signed');
        $folder = null;

        $directories = File::glob($signedFolderPath . '/*/' . $requestId);
        if (!empty($directories) && File::isDirectory($directories[0])) {
            $folder = $directories[0];
        }

        if (!$folder) {
            $tempFolder = storage_path('app/diia_temp/' . $requestId);
            if (File::exists($tempFolder . '/data.json')) {
                $data = json_decode(File::get($tempFolder . '/data.json'), true);
                if ($data['status'] === 'error' || $data['status'] === 'refuse') {
                    return [
                        'success' => false,
                        'status' => $data['status'],
                        'message' => $this->getStatusMessage($data['status'])
                    ];
                }
            }
            // ПЕРЕРОБИТИ
            return [
                'success' => true,
                'status' => 'pending',
                'message' => 'Очікується підписання документа.'
            ];
        }

        return [
            'success' => true,
            'status' => 'done',
            'message' => 'Документ успішно підписано та збережено.'
        ];
    }

    private function getStatusMessage($status)
    {
        switch ($status) {
            case 'done':
                return 'Документ успішно збережено.';
            case 'refuse':
                return 'Підписання документа відхилено.';
            case 'error':
                return 'Виникла помилка.';
            case 'pending':
                return 'Очікування.';
            default:
                return 'Невідомий статус.';
        }   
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

            return [
                'success' => true,
                'status' => 'done',
                'message' => 'Документ успішно збережено.'
            ];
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

    public function onSubmitWrittenRequest()
    {
        try {
            $recipient = post('fields')['choice'] ?? null;
            if (!$recipient) {
                throw new \Exception('Не вказано отримувача звернення.');
            }

            $originalRecipient = $recipient;
            $recipient = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($recipient));
            $date = \Carbon\Carbon::now()->format('Ymd');
            $requestId = (string) \Str::uuid();
            $basePath = storage_path("app/submit_appeal/dep_{$recipient}/{$date}/submit_{$requestId}");

            \File::makeDirectory($basePath, 0775, true, true);

            $formData = post('fields');
            unset($formData['g-recaptcha-response']);
            $formContent = json_encode($formData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            \File::put($basePath . '/form_data.json', $formContent);

            $uploadedFiles = post('files');
            \Log::info('Uploaded files received', ['files' => $uploadedFiles ? array_map(function ($file) {
                return [
                    'name' => $file['name'],
                    'size' => $file['size'],
                    'type' => $file['type']
                ];
            }, (array) $uploadedFiles) : 'No files received']);

            if ($uploadedFiles) {
                foreach ($uploadedFiles as $file) {
                    $fileData = base64_decode(preg_replace('#^data:[^;]+;base64,#', '', $file['data']));
                    if ($fileData === false) {
                        \Log::warning('Invalid base64 data for file', ['filename' => $file['name']]);
                        continue;
                    }
                    $filename = $file['name'];
                    \File::put($basePath . '/' . $filename, $fileData);
                }
            } else {
                \Log::error('No files received in request');
                throw new \Exception('Не завантажено жодного файлу.');
            }

            if (!empty($formData['email'])) {
                try {
                    $result = \Mail::raw("Ми отримали ваше звернення. Воно обробляється.", function($message) use ($formData) {
                        $message->to($formData['email']);
                        $message->subject('Підтвердження отримання звернення');
                        $message->from('office@digital.bukoda.gov.ua', 'Digital Bukoda');
                    });
                    \Log::info("Лист відправлено на {$formData['email']}", ['result' => $result]);
                } catch (\Exception $e) {
                    \Log::error("Помилка при відправці листа користувачеві: " . $e->getMessage(), ['exception' => $e]);
                }
            } else {
                \Log::info("Email користувача порожній, підтверджувальний лист не відправлено.");
            }

            $departmentNames = [
                'apparat' => 'Апарат',
                'dep-agro' => 'Департамент агропромислового розвитку',
                'dep-road' => 'Департамент дорожнього господарства',
                'dep-eco' => 'Департамент економічної політики',
                'dep-culture' => 'Департамент з питань культури, національностей та релігій',
                'dep-safety' => 'Департамент з питань цивільного захисту',
                'dep-int' => 'Департамент міжнародного співробітництва',
                'dep-edu' => 'Департамент освіти і науки',
                'dep-health' => 'Департамент охорони здоров’я',
                'dep-energy' => 'Департамент житлово-комунального господарства та енергоефективності',
                'dep-social' => 'Департамент соціального захисту населення',
                'dep-fin' => 'Департамент фінансів',
                'state-arch' => 'Державний архів Чернівецької області',
                'child-service' => 'Служба у справах дітей',
                'dep-digital' => 'Управління з цифрового розвитку, цифрових трансформацій і цифровізації',
                'dep-vet' => 'Управління з питань ветеранської політики',
                'dep-build' => 'Управління капітального будівництва',
                'dep-sport' => 'Управління молоді та спорту'
            ];
            $fullRecipientName = $departmentNames[$originalRecipient] ?? $originalRecipient;

            $now = Carbon::now();
            $submitDate = $now->format('Y-m-d');
            $submitTime = $now->format('H:i:s');

            $responseArea = isset($formData['response-area']) ? $formData['response-area'] : '';
            $responseLocality = isset($formData['response-locality']) ? $formData['response-locality'] : '';
            $responseStreet = isset($formData['response-street']) ? $formData['response-street'] : '';
            $responsePostal = isset($formData['response-postal']) ? $formData['response-postal'] : '';
            $responsePhone = isset($formData['response-phone']) ? $formData['response-phone'] : 'Не вказано';
            $responseMethod = isset($formData['response-method']) ? $formData['response-method'] : 'Не вказано';
            $fullAddress = trim("$responseArea, $responseLocality, $responseStreet, $responsePostal", ', ');

            $adminMessage = <<<EOD
            Нове письмове звернення
            ----------------------------------------
            Дата: $submitDate,
            Час: $submitTime,\n
            Від кого: {$formData['email']},\n
            Установа: $fullRecipientName,\n
            Метод відповіді: "$responseMethod",\n
            Телефон: $responsePhone,\n
            Адреса відповіді: $fullAddress
            ----------------------------------------
            Прикріплені файли:
            EOD;

            $fileList = [];
            if ($uploadedFiles) {
                foreach ($uploadedFiles as $file) {
                    $fileList[] = "- {$file['name']}";
                }
            } else {
                $fileList[] = "- Немає файлів";
            }
            $adminMessage .= "\n" . implode("\n", $fileList) . "\n----------------------------------------";

            try {
                Mail::raw($adminMessage, function($message) use ($basePath, $uploadedFiles, $requestId) {
                    $message->to('office@digital.bukoda.gov.ua');
                    $message->subject('Нове письмове звернення (ID: submit_' . $requestId . ')');
                    $message->from('bukodagovernment@gmail.com', 'Bukoda Government');
                    if ($uploadedFiles) {
                        foreach ($uploadedFiles as $file) {
                            $filename = $file['name'];
                            $filePath = $basePath . '/' . $filename;
                            if (File::exists($filePath)) {
                                $message->attach($filePath);
                            }
                        }
                    }
                });
                Log::info("Лист адміністратору відправлено для письмового звернення");
            } catch (\Exception $e) {
                Log::error("Помилка при відправці листа адміністратору: " . $e->getMessage(), ['exception' => $e]);
            }

            return [
                'success' => true,
                'status' => 'done',
                'message' => 'Звернення успішно збережене.',
                'requestId' => $requestId
            ];
        } catch (\Exception $e) {
            \Log::error('Помилка при збереженні письмового звернення: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }
}