<?php

namespace App\Http\Controllers\Utils;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use libphonenumber\PhoneNumberUtil;

class HelperController extends Controller
{
    public static bool $cacheEnabled = true;
    public static int $paginationLimit = 20;
    public static int $cacheTimeOut = 3600;

    private static array $schemaColumnCache = [];

    public static function checkSubsStatus($status): string
    {
        return match ($status) {
            1 => "Active",
            0 => "Expired",
            default => "Unknown",
        };
    }

    public static function getSubsColor($status): string
    {
        return match ($status) {
            1 => "green",
            0 => "red",
            default => "gray",
        };
    }

    public static function generateID($prefix = '', $length = 10, bool $appendNumber = true, $stringType = "normal", $postfix = ''): string
    {
        $pool = $appendNumber
            ? '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ'
            : 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';

        $random = '';
        for ($i = 0; $i < $length; $i++) {
            try {
                $index = random_int(0, strlen($pool) - 1);
            } catch (\Random\RandomException $e) {
                $index = mt_rand(0, strlen($pool) - 1);
            }
            $random .= $pool[$index];
        }

        $finalString = $prefix ? $prefix . '_' . $random : $random;

        if ($postfix) {
            $finalString .= $postfix;
        }

        return match ($stringType) {
            'upper' => strtoupper($finalString),
            'lower' => strtolower($finalString),
            default => $finalString,
        };
    }

    public static function generateRandomId($length = 10, $prefix = '', ?string $modelSource = null, $column = 'string_id', bool $appendNumber = false, $stringType = "normal", $postfix = ''): string
    {
        if ($modelSource && class_exists($modelSource)) {
            $modelClass = $modelSource;
            $modelInstance = new $modelClass;
            $table = $modelInstance->getTable();
            $cacheKey = "{$table}_{$column}";
            if (!isset(self::$schemaColumnCache[$cacheKey])) {
                self::$schemaColumnCache[$cacheKey] = Schema::hasColumn($table, $column);
            }
            if (self::$schemaColumnCache[$cacheKey]) {
                do {
                    $finalId = self::generateID(prefix: $prefix, length: $length, appendNumber: $appendNumber, stringType: $stringType, postfix: $postfix);
                    $exists = $modelClass::where($column, $finalId)->exists();
                } while ($exists);
            } else {
                $finalId = self::generateID(prefix: $prefix, length: $length, appendNumber: $appendNumber, stringType: $stringType, postfix: $postfix);
            }
        } else {
            $finalId = self::generateID(prefix: $prefix, length: $length, appendNumber: $appendNumber, stringType: $stringType, postfix: $postfix);
        }
        return $finalId;
    }

    public static function getIpAndCountry(Request $request, $ip = null): array
    {
        $ipAddress = $ip ?? ApiController::findIp($request);
        return self::getCountryByIp($ipAddress);
    }

    public static function getCountryByIp($ipAddress): array
    {
        $location = function_exists('GeoIP') ? GeoIP($ipAddress) : ['iso_code' => 'IN', 'country' => 'India', 'currency' => 'INR'];

        $countryCode = $location['iso_code'] ?? 'IN';
        $countryName = $location['country'] ?? 'India';
        $currency = $location['currency'] ?? 'INR';

        return [
            'ip' => $ipAddress,
            'cc' => strtoupper($countryCode),
            'cn' => $countryName,
            'cur' => strtoupper($currency),
            'symbol' => strtoupper($currency) === "INR" ? "₹" : "$",
        ];
    }

    public static function normalizePhoneNumber(?string $phone): string
    {
        $fallbackPhone = '9999999999';
        if (empty($phone)) {
            return $fallbackPhone;
        }

        try {
            $phoneUtil = PhoneNumberUtil::getInstance();
            $parsedPhone = $phoneUtil->parse(str_starts_with($phone, '+') ? $phone : '+' . $phone);
            return $phoneUtil->isValidNumber($parsedPhone) ? (string) $parsedPhone->getNationalNumber() : $fallbackPhone;
        } catch (\Throwable $e) {
            return $fallbackPhone;
        }
    }

    public static function getAppIdByPackageName(Request $request): int
    {
        return (int) ($request->input('app_id') ?: 1);
    }
}
