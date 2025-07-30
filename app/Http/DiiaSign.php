<?php namespace Backend\Controllers;

use Backend\Classes\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Session;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class DiiaSign extends Controller
{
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
                'region' => $pendingData['region'],
                'district' => $pendingData['district'],
                'location' => $pendingData['location'],
                'street' => $pendingData['street'],
                'house' => $pendingData['house'],
                'subject_cn' => $cn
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
}