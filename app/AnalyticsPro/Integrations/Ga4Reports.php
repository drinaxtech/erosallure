<?php

namespace App\AnalyticsPro\Integrations;

use GuzzleHttp\Client;

final class Ga4Reports
{
    public const METRICS = ['activeUsers', 'sessions', 'screenPageViews', 'ecommercePurchases', 'purchaseRevenue'];
    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public function __construct() {}

    public function available(): bool
    {
        $path = config('analytics-pro-reporting.ga4_service_account_file');
        return is_string($path) && $path !== '' && is_readable($path);
    }

    private function credentials(): array
    {
        $path = config('analytics-pro-reporting.ga4_service_account_file');
        $real = is_string($path) ? realpath($path) : false;
        $public = realpath(public_path());
        if (! $real || ! $public || str_starts_with($real, $public.DIRECTORY_SEPARATOR)
            || str_starts_with($real, storage_path('app/public').DIRECTORY_SEPARATOR)
            || ! is_file($real) || ! is_readable($real) || filesize($real) > 65536) {
            throw new \RuntimeException('GA4 credentials unavailable');
        }
        $data = json_decode(file_get_contents($real), true, 16, JSON_THROW_ON_ERROR);
        if (($data['type'] ?? '') !== 'service_account'
            || ! filter_var($data['client_email'] ?? '', FILTER_VALIDATE_EMAIL)
            || ! is_string($data['private_key'] ?? null)) {
            throw new \RuntimeException('Invalid GA4 credentials');
        }
        return $data;
    }

    private static function base64url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    public static function assertion(array $credentials, int $now): string
    {
        $header = ['alg'=>'RS256', 'typ'=>'JWT'];
        $claims = [
            'iss'=>$credentials['client_email'],
            'scope'=>'https://www.googleapis.com/auth/analytics.readonly',
            'aud'=>self::TOKEN_URL,
            'iat'=>$now,
            'exp'=>$now+600,
        ];
        $unsigned = self::base64url(json_encode($header, JSON_THROW_ON_ERROR)).'.'
            .self::base64url(json_encode($claims, JSON_THROW_ON_ERROR));
        if (! openssl_sign($unsigned, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Cannot sign Google assertion');
        }
        return $unsigned.'.'.self::base64url($signature);
    }

    public static function validProperty(string $property): bool
    {
        return preg_match('/^[0-9]{1,20}$/D', $property) === 1;
    }

    public function report(string $property, int $days): array
    {
        if (! self::validProperty($property) || ! in_array($days, [7,30,90], true)) {
            throw new \InvalidArgumentException('Invalid report parameters');
        }
        // Fixed Google endpoints, redirects disabled. No storefront event or customer data is sent.
        $client = new Client([
            'connect_timeout'=>4, 'timeout'=>15, 'allow_redirects'=>false,
            'http_errors'=>false, 'verify'=>true, 'debug'=>false,
        ]);
        $auth = $client->request('POST', self::TOKEN_URL, [
            'headers'=>['Accept'=>'application/json'],
            'form_params'=>[
                'grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'=>self::assertion($this->credentials(), time()),
            ],
            'allow_redirects'=>false, 'http_errors'=>false,
        ]);
        if ($auth->getStatusCode() !== 200) {
            throw new \RuntimeException('Google authentication failed');
        }
        $token = json_decode((string)$auth->getBody(), true, 16, JSON_THROW_ON_ERROR)['access_token'] ?? null;
        if (! is_string($token) || $token === '') {
            throw new \RuntimeException('Google authentication failed');
        }
        $report = $client->request('POST', 'https://analyticsdata.googleapis.com/v1beta/properties/'.$property.':runReport', [
            'headers'=>['Accept'=>'application/json','Authorization'=>'Bearer '.$token],
            'json'=>[
                'dateRanges'=>[['startDate'=>$days.'daysAgo','endDate'=>'yesterday']],
                'metrics'=>array_map(fn($name)=>['name'=>$name], self::METRICS),
                'limit'=>1,
            ],
            'allow_redirects'=>false, 'http_errors'=>false,
        ]);
        if ($report->getStatusCode() !== 200) {
            throw new \RuntimeException('Google reporting request failed');
        }
        return self::parse(json_decode((string)$report->getBody(), true, 32, JSON_THROW_ON_ERROR));
    }

    public static function parse(array $report): array
    {
        $headers = array_column($report['metricHeaders'] ?? [], 'name');
        if ($headers !== self::METRICS) {
            throw new \RuntimeException('Unexpected Google report format');
        }
        $row = $report['rows'][0]['metricValues'] ?? [];
        $values = [];
        foreach (self::METRICS as $i=>$name) {
            $raw = $row[$i]['value'] ?? null;
            $values[$name] = is_numeric($raw) ? (string) $raw : null;
        }
        $currency = $report['metadata']['currencyCode'] ?? null;
        return [
            'metrics'=>$values,
            'currency'=>is_string($currency) && preg_match('/^[A-Z]{3}$/D', $currency) ? $currency : null,
            'thresholded'=>($report['metadata']['subjectToThresholding'] ?? false) === true,
            'empty'=>! isset($report['rows'][0]),
        ];
    }
}
