<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypt;
use App\Core\Env;
use App\Core\Http;
use App\Core\Settings;

/** Companies House Public Data API (free key from developer.company-information.service.gov.uk). */
final class CompaniesHouse
{
    public static function configured(): bool
    {
        return Crypt::decrypt(Settings::get('ch_api_key')) !== '';
    }

    private static function get(string $path, array $query = []): array
    {
        $key = Crypt::decrypt(Settings::get('ch_api_key'));
        if ($key === '') {
            throw new \RuntimeException('Add a Companies House API key in Admin > Integrations.');
        }
        $base = rtrim(Env::get('CH_API_BASE', 'https://api.company-information.service.gov.uk'), '/');
        $url = $base . $path . ($query ? '?' . http_build_query($query) : '');
        $res = Http::request('GET', $url, ['Authorization: Basic ' . base64_encode($key . ':')], null, 30);
        if ($res['status'] === 404) {
            return [];
        }
        if ($res['status'] >= 400) {
            throw new \RuntimeException('Companies House returned HTTP ' . $res['status'] . '. Check your API key.');
        }
        return is_array($res['json']) ? $res['json'] : [];
    }

    /** New companies by date range, location and SIC codes. */
    public static function newCompanies(string $from, string $to, string $location = '', array $sic = [], int $size = 100): array
    {
        $q = [
            'incorporated_from' => $from,
            'incorporated_to' => $to,
            'company_status' => 'active',
            'size' => min(max($size, 1), 500),
        ];
        if ($location !== '') {
            $q['location'] = $location;
        }
        if ($sic) {
            $q['sic_codes'] = implode(',', $sic);
        }
        return self::get('/advanced-search/companies', $q)['items'] ?? [];
    }

    /** Search the register by name (used to confirm a business found on the web is a limited company). */
    public static function search(string $name, int $size = 5): array
    {
        return self::get('/search/companies', ['q' => $name, 'items_per_page' => min(max($size, 1), 20)])['items'] ?? [];
    }

    /** Full company record, including whether accounts or the confirmation statement are overdue. */
    public static function profile(string $number): array
    {
        return self::get('/company/' . rawurlencode($number));
    }

    public static function officers(string $number): array
    {
        return self::get('/company/' . rawurlencode($number) . '/officers', ['items_per_page' => 10])['items'] ?? [];
    }
}
