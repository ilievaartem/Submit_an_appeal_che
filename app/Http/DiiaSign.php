<?php namespace Backend\Controllers;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Session;
use Carbon\Carbon;

class DiiaSign extends Controller
{
    //TODO Зберігати дані в одній папці та спершу пройти підпис, а потім все разом зберігати, а не надсилати дані, а потім підпис, якщо його взагалі зроблять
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
                Log::error('Missing requestId in header');
                return response()->json(['success' => false, 'error' => 'Missing requestId'], 400);
            }

            $encodedData = request()->input('encodeData');
            if (!$encodedData) {
                Log::error('Missing encodeData: ' . json_encode(request()->all()));
                return response()->json(['success' => false, 'error' => 'Missing encodeData'], 400);
            }

            $signedData = json_decode(base64_decode($encodedData), true);
            if (!$signedData || !isset($signedData['signedItems'][0]['signature'])) {
                Log::error('Invalid encodeData format: ' . json_encode($signedData));
                return response()->json(['success' => false, 'error' => 'Invalid encodeData format'], 400);
            }

            $signature = $signedData['signedItems'][0]['signature'];

            $recipient = Session::get('diia_recipient', 'unknown');
            $date = Carbon::now()->format('Y-m-d');
            $folder = storage_path('app/diia_signed/' . $date . '_' . $recipient . '/' . $requestId);
            if (!File::exists($folder)) {
                File::makeDirectory($folder, 0755, true);
            }

            $savePath = $folder . '/signed.p7s';
            File::put($savePath, base64_decode($signature));

            Log::info("Diia signed document saved", ['path' => $savePath]);
            return response()->json(['success' => true], 200);

        } catch (\Exception $e) {
            Log::error("Diia error: " . $e->getMessage(), ['exception' => $e]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }
}