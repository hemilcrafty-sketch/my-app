<?php

namespace App\Http\Controllers\Utils;

use Illuminate\Http\Request;

class ResponseHandler extends Controller
{

    private const showDecoded = false;

    public static function sendResponse(Request $request, ResponseInterface $response, bool $noIndex = false, bool $showDecoded = false): array|string
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
        return $response->toArray($noIndex);
    }

    public static function sendRealResponse(ResponseInterface|array $response, $noIndex = false): array
    {
        if (is_array($response)) return $response;
        return $response->toArray($noIndex);
    }

    public static function sendEncryptedResponse(Request $request, $array, $noIndex = false): array|string
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
        if ($noIndex) {
            $array['noIndex'] = true;
        }

        return $array;
    }

    public static function sendRawResponse(Request $request, array $response, $noIndex = false, bool $showDecoded = false): array|string
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
        if ($noIndex) {
            $response['noIndex'] = true;
        }

        return $response;
    }
}
