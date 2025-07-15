<?php
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

function onHashFile(){
  try {
    if (!Input::hasFile('userfile')) {
      throw new Exception('Файл не завантажено!');
    }

      $file = Input::file('userfile');
      $filePath = $file->getRealPath();

      $contents = file_get_contents($filePath);
      $hashBinary = hash('sha256', $contents, true);
      $hashBase64 = base64_encode($hashBinary);

      if (strlen(base64_decode($hashBase64)) !== 32) {
        throw new Exception('Хеш має бути 32 байти (SHA-256). Зараз: ' . strlen(base64_decode($hashBase64)));
      }

      Session::put('diia_hash', $hashBase64);
      Session::put('diia_filename', $file->getClientOriginalName());

      return [
        '#resultArea' => "<pre>Хеш згенеровано: $hashBase64</pre>"
      ];
  } catch (Exception $e) {
    return [      
      '#resultArea' => '<pre>Помилка: ' . $e->getMessage() . '</pre>'
    ];
  }
}

function onSignRequest() {
  $diiaHost = 'https://api2s.diia.gov.ua';
  $acquirerToken = 'bukoda_test_token_sgk502';
  $authAcquireToken = 'YWNxdWlyZXJfMTE1NDpidWtvZGFfdGVzdF90b2tlbl9zZ2s1MDI=';

  $fileHash = Session::get('diia_hash');
  $fileName = Session::get('diia_filename');

  if (!$fileHash || !$fileName) {
    return ['#tokenArea' => '<pre>Спочатку завантажте файл для генерації хешу</pre>'];
  }

  try {
    // 1. Авторизація
    $auth = Http::withHeaders([
      'accept' => 'application/json',
      'Authorization' => 'Basic ' . $authAcquireToken,
    ])->get("$diiaHost/api/v1/auth/acquirer/$acquirerToken");

    if (!$auth->successful()) throw new Exception('Авторизація: ' . $auth->body());
    $token = $auth->json()['token'];
    Session::put('diia_token', $token);

    // 2. Branch
    $branchId = Session::get('diia_branch_id');
    if (!$branchId) {
      $branch = Http::withHeaders([
        'Authorization' => "Bearer $token",
        'Content-Type' => 'application/json'
      ])->post("$diiaHost/api/v2/acquirers/branch", [
        "customFullName" => "ЦНАП Буковина",
        "customFullAddress" => "м. Чернівці, вул. Центральна, 1",
        "name" => "ЦНАП №1",
        "email" => "cnap@bukoda.gov.ua",
        "region" => "Чернівецька обл.",
        "district" => "Чернівецький р-н",
        "location" => "м. Чернівці",
        "street" => "вул. Центральна",
        "house" => "1",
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
        "name" => "Пропозиція для підпису через Дія",
        "scopes" => ["diiaId" => ["hashedFilesSigning"]]
      ]);

      if (!$offer->successful()) throw new Exception('Створення offer: ' . $offer->body());
      $offerId = $offer->json()['_id'];
      Session::put('diia_offer_id', $offerId);
    }

    // 4. Offer Request (deeplink)
    $uuid = (string) Str::uuid();
    $deeplink = Http::withHeaders([
      'Authorization' => "Bearer $token",
      'Content-Type' => 'application/json'
    ])->post("$diiaHost/api/v2/acquirers/branch/$branchId/offer-request/dynamic", [
      "offerId" => $offerId,
      "returnLink" => "https://digital.bukoda.gov.ua/diia-sign",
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
              "fileHash" => $fileHash
            ]
          ]
        ]
      ]
    ]);

    if (!$deeplink->successful()) throw new Exception('Створення deeplink: ' . $deeplink->body());

    $link = $deeplink->json()['deeplink'];
    $qr = "https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=" . urlencode($link);

    return [
      '#tokenArea' => "<pre>Deeplink: $link</pre><img src=\"$qr\" alt=\"QR для Дії\" />"
    ];

  } catch (Exception $e) {
    return ['#tokenArea' => '<pre>' . $e->getMessage() . '</pre>'];
  }
}
?>