<?php
use Illuminate\Support\Facades\Http;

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

      return [
        '#resultArea' => $this->renderPartial('check-hash', [
          'success' => true,
          'hashBase64' => $hashBase64
        ])
      ];
  } catch (Exception $e) {
    return [
      '#resultArea' => $this->renderPartial('check-hash', [
        'success' => false,
        'error' => $e->getMessage()
      ])
    ];
  }
}

function onSignRequest() {
  $diiaHost = 'https://api2s.diia.gov.ua';
  $acquirerToken = 'bukoda_test_token_sgk502';
  $authAcquireToken = 'YWNxdWlyZXJfMTE1NDpidWtvZGFfdGVzdF90b2tlbl9zZ2s1MDI=';
  /** $acquirerId = 'acquirer_1154'; */
  /** $authAcquireToken = base64_encode($acquirerId . ':' . $acquirerToken); */

  try {
    $response = Http::withHeaders([
      'accept' => 'application/json',
      'Authorization' => 'Basic ' . $authAcquireToken,
    ])->get("{$diiaHost}/api/v1/auth/acquirer/{$acquirerToken}");

    if ($response->successful()) {
      $sessionToken = $response->json()['token'];
      return [
        '#tokenArea' => $this->renderPartial('check-token', [
          'success' => true,
          'sessionToken' => $sessionToken
        ])
      ];
    } else {
      return [
        '#tokenArea' => $this->renderPartial('check-token', [
          'success' => false,
          'error' => 'Сервер повернув помилку: ' . $response->body()
        ])
      ];
      /** return ['#tokenArea' => '<pre>Authorization header: Basic YWNxdWlyZXJfMTE1NDpidWtvZGFfdGVzdF90b2tlbl9zZ2s1MDI=</pre>'];*/
    }
  } catch (\Exception $e) {
    return [
      '#tokenArea' => $this->renderPartial('check-token', [
        'success' => false,
        'error' => 'Виняток: ' . $e->getMessage()
      ])
    ];    
  }
}
?>