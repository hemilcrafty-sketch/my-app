<?php

namespace App\Http\Controllers\Utils;

use Illuminate\Http\Request;

class ApiController extends Controller
{
    public array|null|string $uid = null;
    public array|null|string $deviceId;
    public string $testingUid = "YTC1UOvR05hSKSkJSXFnb6LUFAi1";
    public string|null $clientIp = null;
    private Request $request;

    public function __construct(Request $request)
    {
        $this->deviceId = $request->cookie('dvi') ?? $request->header('dvi');
        $this->uid = $request->input('u') ?? $request->input('uid');

        $this->clientIp = $request->header('Client-Ip');
        $request->clientIp = $this->clientIp;

        $request->uid = $this->uid;
        $request->isTester = $this->isTester();

        $request->appId = HelperController::getAppIdByPackageName($request);

        $this->request = $request;
    }

    public static function sendSuccessed(Request $request, string $msg = "Loaded!!", array $datas = [], bool $noIndex = false, bool $showDecoded = false): array|string
    {
        return ResponseHandler::sendResponse(request: $request, response: new ResponseInterface(200, true, $msg, $datas), noIndex: $noIndex, showDecoded: $showDecoded);
    }

    public static function sendFailed(Request $request, int $statusCode = 401, string $msg = "Something went wrong", array $datas = [], bool $noIndex = false, bool $showDecoded = false): array|string
    {
        return ResponseHandler::sendResponse(request: $request, response: new ResponseInterface($statusCode, false, $msg, $datas), noIndex: $noIndex, showDecoded: $showDecoded);
    }

    public function successed(string $msg = "Loaded!!", array $datas = [], bool $noIndex = false, bool $showDecoded = false): array|string
    {
        return ResponseHandler::sendResponse(request: $this->request, response: new ResponseInterface(200, true, $msg, $datas), noIndex: $noIndex, showDecoded: $showDecoded);
    }

    public function failed(int $statusCode = 401, string $msg = "Something went wrong", array $datas = [], bool $noIndex = false, bool $showDecoded = false): array|string
    {
        return ResponseHandler::sendResponse(request: $this->request, response: new ResponseInterface($statusCode, false, $msg, $datas), noIndex: $noIndex, showDecoded: $showDecoded);
    }

    public function sendResponse(array $response, bool $noIndex = false, bool $showDecoded = false): array|string
    {
        return ResponseHandler::sendRawResponse($this->request, $response, noIndex: $noIndex, showDecoded: $showDecoded);
    }

    public function isTester($uid = null): bool
    {
        return $this->testingUid == ($uid ?? $this->uid);
    }

    public static function getPageUrl(Request $request): ?string
    {
        $pageUrl = $request->header("page-url");
        if (empty($pageUrl)) $pageUrl = $request->header("Page-Url");
        if (empty($pageUrl)) $pageUrl = $request->header("X-Real-Page");
        if (empty($pageUrl)) $pageUrl = $request->header("x-real-page");
        return $pageUrl;
    }

    public function isFakeRequest(Request $request): bool
    {
        if ($request->isMethod('get')) return true;
        if (!DomainChecker::isValidDomain($request)) return true;
        if ($this->checkAuthKey()) return true;
        return false;
    }

    public function isFakeRequestAndUser(Request $request): bool
    {
        if ($request->isMethod('get')) return true;
        if (!DomainChecker::isValidDomain($request)) return true;
        if ($this->checkAuthKeyAndUid()) return true;
        return false;
    }

    public function isFakeRequestAndCreator(Request $request): bool
    {
        if ($request->isMethod('get')) return true;
        if (!DomainChecker::isValidDomain($request)) return true;
        if ($this->checkAuthKeyAndCreator()) return true;
        return false;
    }
    public function isFakeRequestAndHOC(Request $request): bool
    {
        if ($request->isMethod('get')) return true;
        if (!DomainChecker::isValidDomain($request)) return true;
        if ($this->checkAuthKeyAndHOC()) return true;
        return false;
    }

    public function isFromBgRemoverDomain(Request $request): bool
    {
        if (DomainChecker::isValidDomain($request)) return true;
        return false;
    }

    private function checkAuthKey(): bool
    {
        return false;
    }

    private function checkAuthKeyAndUid(): bool
    {
        if (is_null($this->uid) || is_array($this->uid)) return true;
        $userData = UserData::where("uid", $this->uid)->exists();
        if (!$userData) return true;
        return false;
    }

    private function checkAuthKeyAndCreator(): bool
    {
        if (is_null($this->uid) || is_array($this->uid)) return true;

        $userData = UserData::where('uid', $this->uid)
            ->exists();

        if (!$userData) return true;
        return false;
    }

    private function checkAuthKeyAndHoc(): bool
    {
        if (is_null($this->uid) || is_array($this->uid)) return true;
        // TODO - need to enable this condition
        // $userData = UserData::where('uid', $this->uid)
        //     ->whereHasRole([DesignerTypeEnum::HOC])
        //     ->exists();
        $userData = UserData::where('uid', $this->uid)
            ->where('hoc', 1)
            ->exists();
        if (!$userData) return true;
        return false;
    }

    public static function findIp(Request $request): string
    {
        $clientIP = $request->header('Client-Ip');

        $defaultUserIp = '89.116.134.215';
        //        $userIp = $request->clientIp ?? ApiController::getUserIp($request);
        $userIp = !is_null($clientIP) ? ($clientIP) : ApiController::getUserIp($request);
        if (!$userIp || $userIp == $defaultUserIp) {
            $userIp = $request->header('X-Forwarded-For', $defaultUserIp);
        }
        return $userIp ?? $defaultUserIp;
    }

    public static function getUserIp(Request $request): array|string|null
    {
        return $request->header('CF-Connecting-IP') ?? $request->header('Client-Ip') ?? $request->ip();
    }

    public static function isLocalhost(Request $request): bool
    {
        // Check 1: host name is localhost
        $host = strtolower($request->getHost());
        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return true;
        }

        // Check 2: frontend page URL contains 'localhost'
        $pageUrl = ApiController::getPageUrl($request) ?? '';
        return str_contains(strtolower($pageUrl), 'localhost');
    }
}
