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
        // Carbon::setDefaultTimezone('Europe/Kyiv');
        
        $this->diiaHost = env('DIIA_API_HOST');
        $this->acquirerToken = env('DIIA_ACQUIRER_TOKEN');
        $this->authAcquireToken = env('DIIA_AUTH_TOKEN');
        $this->recaptchaSecret = env('RECAPTCHA_SECRET_KEY');
    }

    /*     * Handles the request to initiate the signing process.
     * Validates input, prepares data, and interacts with Diia API to create a signing request.
     *
     * @return array
     */
    public function onSignRequest()
    {
        \Log::info('onSignRequest called', ['input' => post()]);
        try {
            $postAll = request()->all();

            $fields = post('fields');
            if (is_string($fields)) {
                $decoded = json_decode($fields, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $fields = $decoded;
                }
            }
            $fields = is_array($fields) ? $fields : [];

            $get = fn($key, $default = '') => $fields[$key] ?? post($key, $default);

            $recipient = $get('choice', $get('recipient', ''));
            $name = $get('name', post('name', ''));
            $emailCandidate = $get('email', post('email', ''));
            $text = $get('text', post('text', ''));
            $district = $get('area', $get('district', $get('region', '')));
            $location = $get('locality', post('locality', ''));
            $street = $get('street', post('street', ''));
            $house = $get('postal', $get('house', post('postal', '')));
            $responseMethod = $get('response-method', post('response-method', 'email'));
            $responsePhone = $get('response-phone', post('response-phone', ''));

            $findEmailRecursive = function ($data) use (&$findEmailRecursive) {
                if (!is_array($data)) return null;
                foreach ($data as $k => $v) {
                    if (is_string($k) && stripos($k, 'email') !== false && is_string($v) && trim($v) !== '') {
                        return trim($v);
                    }
                    if (is_array($v)) {
                        $found = $findEmailRecursive($v);
                        if ($found) return $found;
                    }
                }
                return null;
            };
            if (empty($emailCandidate)) {
                $fallback = $findEmailRecursive($postAll);
                if ($fallback) {
                    $emailCandidate = $fallback;
                }
            }

            $email = is_string($emailCandidate) ? preg_replace('/[^\P{C}\n]+/u', '', trim($emailCandidate)) : '';
            $districtTrimmed = is_string($district) ? trim($district) : '';
            $name = is_string($name) ? trim($name) : '';
            $text = is_string($text) ? trim($text) : '';

            $rawElectronic = post('is_electronic', post('isElectronic', $postAll['is_electronic'] ?? null));
            $isElectronic = in_array($rawElectronic, [true, '1', 1, 'true', 'on', 'yes'], true);

            if ($isElectronic && (mb_strtolower($responseMethod, 'UTF-8') === mb_strtolower('email', 'UTF-8'))) {    
                $trimmedEmail = trim($email);
                if (empty($trimmedEmail)) {
                    \Log::warning('Empty email when response method is email', [
                        'responseMethod' => $responseMethod
                    ]);
                    return ['#tokenArea' => '<pre>Будь ласка, введіть адресу email!</pre>'];
                }
                
                if (!preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $trimmedEmail)) {
                    \Log::warning('Invalid email format', [
                        'email' => $trimmedEmail
                    ]);
                    return ['#tokenArea' => '<pre>Будь ласка, введіть коректну адресу email!</pre>'];
                }
                
                $email = $trimmedEmail;
            }

            if (mb_strlen($districtTrimmed ?? '', 'UTF-8') < 4) {
                \Log::warning('District validation failed', ['district' => $district, 'districtTrimmed' => $districtTrimmed]);
                return ['#tokenArea' => '<pre>Район має містити щонайменше 4 символи!</pre>'];
            }

            if (empty($recipient) || empty($name) || empty($text) ||
                empty($districtTrimmed) || empty($location) || empty($street) || empty($house)) {
                \Log::warning('Required fields missing', compact('recipient','name','text','districtTrimmed','location','street','house'));
                return ['#tokenArea' => '<pre>Заповніть усі обов’язкові поля!</pre>'];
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
                'request_id'      => $requestId,
                'recipient'       => $recipient,
                'name'            => $name,
                'email'           => $email,
                'text'            => $text,
                'district'        => $district,
                'location'        => $location,
                'street'          => $street,
                'house'           => $house,
                'response_method' => $responseMethod,
                'response_phone'  => $responsePhone,
                'filename'        => $fileName,
                'status'          => 'pending',
                'created_at'      => Carbon::now()->toDateTimeString(),
            ];

            File::put($tempFolder . '/data.json', json_encode($normalizedData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            \Log::info('Data saved to data.json', $normalizedData);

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
                'apparat' => 'zvern@bukoda.gov.ua',
                'dep-region' => 'regdevdep@bukoda.gov.ua',
                'dep-commun' => 'communicationsdep@bukoda.gov.ua',
                'dep-build' => 'ukb@bukoda.gov.ua',
                'dep-life' => 'uzhkg@bukoda.gov.ua',
                'dep-social' => 'depszn@bukoda.gov.ua',
                'dep-health' => 'office@doz.bukoda.gov.ua',
                'dep-fin' => 'df_registrator@bukoda.gov.ua',
                'dep-safety' => 'oborona@bukoda.gov.ua',
                'dep-edu' => 'edsciencedep@bukoda.gov.ua',
                'state-arch' => 'arсhive_cv@arch.gov.ua',
                'child-service' => 'ssd@bukoda.gov.ua',
                'dep-eco' => 'ecology@bukoda.gov.ua',
                'dep-agro' => 'apk@bukoda.gov.ua',
                'dep-culture' => 'uprcult@bukoda.gov.ua',
                'dep-digital' => 'office@digital.bukoda.gov.ua',
                'dep-vet' => 'upvp@bukoda.gov.ua',
                'dep-population' => 'uczn@bukoda.gov.ua',
                'dep-sport' => 'ums@bukoda.gov.ua',
                'legal-management' => 'yuryst@bukoda.gov.ua'
            ];
            $branchEmail = $departmentEmails[$recipient] ?? 'office@digital.bukoda.gov.ua';

            $displayNames = [
                'apparat' => '"Апарат"',
                'dep-region' => '"Департамент регіонального розвитку"',
                'dep-commun' => '"Департамент комунікацій"',
                'dep-build' => '"Департамент капітального будівництва"',
                'dep-life' => '"Департамент систем життєзабезпечення"',
                'dep-social' => '"Департамент соціального захисту населення"',
                'dep-health' => '"Департамент охорони здоров’я"',
                'dep-fin' => '"Департамент фінансів"',
                'dep-safety' => '"Департамент оборонної роботи"',
                'dep-edu' => '"Департамент освіти і науки"',
                'state-arch' => '"Державний архів Чернівецької області"',
                'child-service' => '"Служба у справах дітей"',
                'dep-eco' => '"Управління екології та природних ресурсів"',
                'dep-agro' => '"Управління агропромислового розвитку"',
                'dep-culture' => '"Управління культури"',
                'dep-digital' => '"Управління цифрового розвитку, цифрових трансформацій і цифровізації"',
                'dep-vet' => '"Управління з питань ветеранської політики"',
                'dep-population' => '"Управління цивільного захисту населення"',
                'dep-sport' => '"Управління молоді та спорту"',
                'legal-management' => '"Юридичне управління"',
            ];
            $fullRecipientName = $displayNames[$recipient] ?? $recipient;

            // 2. Branch (динамічний отримувач)
            $branchId = Session::get('diia_branch_id');
            if (!$branchId) {
                $branchDisplayName = 'Чернівецька обласна військова (державна) адміністрація';
                $branch = Http::withHeaders([
                    'Authorization' => "Bearer $token",
                    'Content-Type' => 'application/json'
                ])->post("$diiaHost/api/v2/acquirers/branch", [
                    "customFullName" => $branchDisplayName,
                    "customFullAddress" => $branchCustomFullAddress,
                    "name" => $branchDisplayName,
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
                        "customFullName" => $branchDisplayName,
                            "customFullAddress" => $branchCustomFullAddress,
                            "name" => $branchDisplayName,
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
                        "name" => "Звернення до $fullRecipientName",
                        "returnLink" => (request()->getSchemeAndHttpHost() . '/appeal-form'),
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

            Log::info('Deeplink response:', 
            [
                'status' => $deeplink->status(),
                'headers' => $deeplink->headers(),
                'body' => $deeplink->body(),
                'response' => $deeplink->json()
            ]);

            if (!$deeplink->successful()) {
                Log::error('Deeplink creation failed', [
                    'status' => $deeplink->status(),
                    'response' => $deeplink->body()
                ]);
                throw new \Exception('Створення deeplink: ' . $deeplink->body());
            }

            Session::put('diia_request_id', $uuid);

            Session::put('diia_request_timestamp_' . $uuid, Carbon::now()->timestamp);

            $link = $deeplink->json()['deeplink'];
            $qr = "https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=" . urlencode($link);

            return [
                'success' => true,
                'status' => 'pending',
                'requestId' => $uuid,
                'deeplink' => $link,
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
                                statusElement = document.getElementById('status'),
                                expireInSeconds = 180;

                            if (window && window.console && typeof console.debug === 'function') {
                                console.debug('Diia tokenArea initialized — timer started');
                            }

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

    /**
     * Handles the reception of a signed document from the Diia API.
     *
     * @return array
     */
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
                    'response_method' => $pendingData['response_method'],
                    'response_phone' => $pendingData['response_phone'] ?? ''
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            File::put($signedFolder . '/signed.p7s', base64_decode($signature));

            $pendingData['status'] = 'done';
            File::put($dataFile, json_encode($pendingData, JSON_PRETTY_PRINT));

            Session::forget(['diia_offer_id', 'diia_branch_id', 'diia_token', 'diia_request_id']);

            $departmentNames = [
                'apparat' => 'Апарат',
                'dep-region' => 'Департамент регіонального розвитку',
                'dep-commun' => 'Департамент комунікацій',
                'dep-build' => 'Департамент капітального будівництва',
                'dep-life' => 'Департамент систем життєзабезпечення',
                'dep-social' => 'Департамент соціального захисту населення',
                'dep-health' => 'Департамент охорони здоров\'я',
                'dep-fin' => 'Департамент фінансів',
                'dep-safety' => 'Департамент оборонної роботи',
                'dep-edu' => 'Департамент освіти і науки',
                'state-arch' => 'Державний архів Чернівецької області',
                'child-service' => 'Служба у справах дітей',
                'dep-eco' => 'Управління екології та природних ресурсів',
                'dep-agro' => 'Управління агропромислового розвитку',
                'dep-culture' => 'Управління культури',
                'dep-digital' => 'Управління цифрового розвитку, цифрових трансформацій і цифровізації',
                'dep-vet' => 'Управління з питань ветеранської політики',
                'dep-population' => 'Управління цивільного захисту населення',
                'dep-sport' => 'Управління молоді та спорту',
                'legal-management' => 'Юридичне управління',
            ];
            $fullRecipientName = $departmentNames[$recipient] ?? $recipient;

            $departmentEmails = [
                'apparat' => 'zvern@bukoda.gov.ua',
                'dep-region' => 'regdevdep@bukoda.gov.ua',
                'dep-commun' => 'communicationsdep@bukoda.gov.ua',
                'dep-build' => 'ukb@bukoda.gov.ua',
                'dep-life' => 'uzhkg@bukoda.gov.ua',
                'dep-social' => 'depszn@bukoda.gov.ua',
                'dep-health' => 'office@doz.bukoda.gov.ua',
                'dep-fin' => 'df_registrator@bukoda.gov.ua',
                'dep-safety' => 'oborona@bukoda.gov.ua',
                'dep-edu' => 'edsciencedep@bukoda.gov.ua',
                'state-arch' => 'arсhive_cv@arch.gov.ua',
                'child-service' => 'ssd@bukoda.gov.ua',
                'dep-eco' => 'ecology@bukoda.gov.ua',
                'dep-agro' => 'apk@bukoda.gov.ua',
                'dep-culture' => 'uprcult@bukoda.gov.ua',
                'dep-digital' => 'office@digital.bukoda.gov.ua',
                'dep-vet' => 'upvp@bukoda.gov.ua',
                'dep-population' => 'uczn@bukoda.gov.ua',
                'dep-sport' => 'ums@bukoda.gov.ua',
                'legal-management' => 'yuryst@bukoda.gov.ua'
            ];
            $adminEmail = $departmentEmails[$recipient] ?? 'office@digital.bukoda.gov.ua';

            $now = Carbon::now();
            $submitDate = $now->format('Y-m-d');
            $submitTime = $now->format('H:i:s');
            $expectedResponseDate = $now->addDays(30)->format('Y-m-d');

            $adminMessage = <<<EOD
            Нове електронне звернення
            ----------------------------------------
            Дата: $submitDate,
            Час: $submitTime,\n
            Від кого: {$pendingData['name']},\n
            Email: {$pendingData['email']},\n
            Адреса: {$pendingData['district']}, {$pendingData['location']}, {$pendingData['street']}, {$pendingData['house']},\n
            Звернення до: $fullRecipientName,\n
            Метод відповіді: {$pendingData['response_method']},\n
            Телефон: {$pendingData['response_phone']}\n
            ----------------------------------------
            Текст звернення:\n
            {$pendingData['text']}\n
            ----------------------------------------
            Підписано Дією (CN: $cn)
            EOD;

            try {
                if (!empty($pendingData['email'])) {
                    $confirmationMessage = <<<EOD
                    Дякуємо, ваше звернення прийнято.
                    ----------------------------------------
                    Номер запиту: {$requestId},\n
                    Дата та час подачі: $submitDate, $submitTime,\n
                    Очікувана дата відповіді до $expectedResponseDate,\n
                    Звернення до: $fullRecipientName,\n
                    ----------------------------------------
                    Зміст звернення:
                    {$pendingData['text']}\n
                    ----------------------------------------
                    Ви отримаете відповідь на зазначений варіанті способом зворотнього зв'язку.\n
                    З повагою,\n
                    Чернівецька обласна військова (державна) адміністрація.
                    ----------------------------------------
                    EOD;

                    Mail::raw($confirmationMessage, function ($message) use ($pendingData) {
                        $message->to($pendingData['email'])
                                ->subject('Підтвердження прийняття звернення')
                                ->from('office@digital.bukoda.gov.ua', 'Digital Bukoda');
                    });
                } else {
                    Log::info('Email користувача порожній, підтверджувальний лист не відправлено.');
                }

                $adminEmail = $departmentEmails[$recipient] ?? 'office@digital.bukoda.gov.ua';
                $textFilePath = $signedFolder . '/' . $pendingData['filename'];
                $p7sPathFinal = $signedFolder . '/signed.p7s';
                Mail::raw($adminMessage, function ($message) use ($adminEmail, $requestId, $textFilePath, $p7sPathFinal) {
                    $message->to($adminEmail)
                            ->subject("Нове електронне звернення: {$requestId}")
                            ->from('bukodagovernment@gmail.com', 'Bukoda Government');
                    if (File::exists($textFilePath)) {
                        $message->attach($textFilePath);
                    }
                    if (File::exists($p7sPathFinal)) {
                        $message->attach($p7sPathFinal);
                    }
                });

            } catch (\Exception $e) {
                Log::error('Помилка при відправці листа адміністратору: ' . $e->getMessage(), ['exception' => $e]);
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

    /**
     * Checks the status of a signing request.
     *
     * @return array
     */
    public function onCheckSignStatus()
    {
        $requestId = post('request_id');
        Log::info('onCheckSignStatus called', ['requestId' => $requestId]);
        if (!$requestId) {
            return [
                'success' => false,
                'error' => 'Missing request_id',
                'reset_form' => false
            ];
        }

        $signedFolderPath = storage_path('app/diia_signed');
        $tempFolder = storage_path('app/diia_temp/' . $requestId);
        $dataFile = $tempFolder . '/data.json';

        $directories = File::glob($signedFolderPath . '/*/*/' . $requestId);
        if (!empty($directories) && File::isDirectory($directories[0])) {
            return [
                'success' => true,
                'status' => 'done',
                'message' => 'Документ успішно підписано та збережено.',
                'reset_form' => true
            ];
        }

        if (File::exists($dataFile)) {
            $data = json_decode(File::get($dataFile), true);
            if (!empty($data['status']) && in_array($data['status'], ['error', 'refuse'], true)) {
                return [
                    'success' => false,
                    'status' => $data['status'],
                    'message' => $this->getStatusMessage($data['status']),
                    'reset_form' => true
                ];
            }
        }

        $requestTimestamp = Session::get('diia_request_timestamp_' . $requestId);
        if ($requestTimestamp) {
            $currentTime = Carbon::now()->timestamp;
            $expireTime = 180; 
            if ($currentTime - $requestTimestamp > $expireTime) {
                Session::forget('diia_request_timestamp_' . $requestId);
                return [
                    'success' => false,
                    'status' => 'expired',
                    'message' => 'Час дії запиту минув.',
                    'reset_form' => true
                ];
            }
        } else {
            return [
                'success' => false,
                'status' => 'not_found',
                'message' => 'Запит не знайдено.',
                'reset_form' => true
            ];
        }

        return [
            'success' => true,
            'status' => 'pending',
            'message' => 'Очікується підписання документа.',
            'reset_form' => false
        ];
    }

    /**
     * Returns a user-friendly message for a given status.
     *
     * @param string $status
     * @return string
     */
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

    /**
     * Deletes a folder and its contents.
     *
     * @param string $path
     * @return bool
     */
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

    /**
     * Verifies the reCAPTCHA response.
     *
     * @param string $recaptchaResponse
     * @return bool
     */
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

    /**
     * Handles the submission of a written request.
     *
     * @return array
     */
    public function onSubmitWrittenRequest()
    {
        try {
            $now = Carbon::now();
            $submitDate = $now->format('Y-m-d');
            $submitTime = $now->format('H:i:s');
            $expectedResponseDate = $now->copy()->addDays(30)->format('Y-m-d');

            $recipient = post('fields')['choice'] ?? null;
            if (!$recipient) {
                throw new \Exception('Не вказано отримувача звернення.');
            }

            $originalRecipient = $recipient;
            $recipient = strtolower($recipient);
            $date = \Carbon\Carbon::now()->format('Ymd');
            $requestId = (string) \Str::uuid();
            $basePath = storage_path("app/submit_appeal/{$recipient}/{$date}/submit_{$requestId}");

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

            $departmentNames = [
                'apparat' => 'Апарат',
                'dep-region' => 'Департамент регіонального розвитку',
                'dep-commun' => 'Департамент комунікацій',
                'dep-build' => 'Департамент капітального будівництва',
                'dep-life' => 'Департамент систем життєзабезпечення',
                'dep-social' => 'Департамент соціального захисту населення',
                'dep-health' => 'Департамент охорони здоров\'я',
                'dep-fin' => 'Департамент фінансів',
                'dep-safety' => 'Департамент оборонної роботи',
                'dep-edu' => 'Департамент освіти і науки',
                'state-arch' => 'Державний архів Чернівецької області',
                'child-service' => 'Служба у справах дітей',
                'dep-eco' => 'Управління екології та природних ресурсів',
                'dep-agro' => 'Управління агропромислового розвитку',
                'dep-culture' => 'Управління культури',
                'dep-digital' => 'Управління цифрового розвитку, цифрових трансформацій і цифровізації',
                'dep-vet' => 'Управління з питань ветеранської політики',
                'dep-population' => 'Управління цивільного захисту населення',
                'dep-sport' => 'Управління молоді та спорту',
                'legal-management' => 'Юридичне управління',
            ];
            $fullRecipientName = $departmentNames[$originalRecipient] ?? $originalRecipient;

            $departmentEmails = [
                'apparat' => 'zvern@bukoda.gov.ua',
                'dep-region' => 'regdevdep@bukoda.gov.ua',
                'dep-commun' => 'communicationsdep@bukoda.gov.ua',
                'dep-build' => 'ukb@bukoda.gov.ua',
                'dep-life' => 'uzhkg@bukoda.gov.ua',
                'dep-social' => 'depszn@bukoda.gov.ua',
                'dep-health' => 'office@doz.bukoda.gov.ua',
                'dep-fin' => 'df_registrator@bukoda.gov.ua',
                'dep-safety' => 'oborona@bukoda.gov.ua',
                'dep-edu' => 'edsciencedep@bukoda.gov.ua',
                'state-arch' => 'arсhive_cv@arch.gov.ua',
                'child-service' => 'ssd@bukoda.gov.ua',
                'dep-eco' => 'ecology@bukoda.gov.ua',
                'dep-agro' => 'apk@bukoda.gov.ua',
                'dep-culture' => 'uprcult@bukoda.gov.ua',
                'dep-digital' => 'office@digital.bukoda.gov.ua',
                'dep-vet' => 'upvp@bukoda.gov.ua',
                'dep-population' => 'uczn@bukoda.gov.ua',
                'dep-sport' => 'ums@bukoda.gov.ua',
                'legal-management' => 'yuryst@bukoda.gov.ua'
            ];
            $adminEmail = $departmentEmails[$originalRecipient] ?? 'office@digital.bukoda.gov.ua';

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
            Звернення до: $fullRecipientName,\n
            Метод відповіді: "$responseMethod",\n
            Телефон: $responsePhone,\n
            Адреса відповіді: $fullAddress
            
            Прикріплені файли:
            ----------------------------------------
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
                Mail::raw($adminMessage, function($message) use ($basePath, $uploadedFiles, $requestId, $adminEmail) {
                    $message->to($adminEmail);
                    $message->subject('Нове письмове звернення: submit_' . $requestId . '');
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

            if (!empty($formData['email'])) {
                try {
                    $fileList = [];
                    if ($uploadedFiles) {
                        foreach ($uploadedFiles as $file) {
                            $fileList[] = "- {$file['name']}";
                        }
                    } else {
                        $fileList[] = "- Немає файлів";
                    }
                    $filesString = implode("\n", $fileList);

                    $confirmationMessage = <<<EOD
                    Дякуємо, ваше звернення прийнято.\n
                    ----------------------------------------
                    Номер запиту: {$requestId},\n
                    Дата та час подачі: $submitDate, $submitTime,\n
                    Очікувана дата відповіді до $expectedResponseDate,\n
                    Звернення до: $fullRecipientName,\n

                    Прикріплені файли:
                    $filesString\n

                    Ви отримаете відповідь на зазначений варіанті способом зворотнього зв'язку.\n
                    З повагою,\n
                    Чернівецька обласна військова (державна) адміністрація
                    ----------------------------------------
                    EOD;

                    $result = \Mail::raw($confirmationMessage, function($message) use ($formData, $basePath, $uploadedFiles) {
                        $message->to($formData['email']);
                        $message->subject('Підтвердження отримання звернення');
                        $message->from('office@digital.bukoda.gov.ua', 'Digital Bukoda');
                        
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
                    \Log::info("Лист відправлено на {$formData['email']}", ['result' => $result]);
                } catch (\Exception $e) {
                    \Log::error("Помилка при відправці листа користувачеві: " . $e->getMessage(), ['exception' => $e]);
                }
            } else {
                \Log::info("Email користувача порожній, підтверджувальний лист не відправлено.");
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