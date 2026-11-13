<?php

namespace App\ErosAllure\Import;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ImageFetcher
{
    /**
     * Accept only HTTPS images on AliExpress media domains without credentials or custom ports.
     */
    public static function url(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = str_starts_with($value, '//') ? 'https:'.$value : trim($value);
        $parts = parse_url($value);
        $host = strtolower($parts['host'] ?? '');

        if (
            strlen($value) > 2048
            || ! filter_var($value, FILTER_VALIDATE_URL)
            || ($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['port'])
            || ! preg_match('/(?:^|\.)(alicdn\.com|aliexpress-media\.com)$/', $host)
        ) {
            return null;
        }

        return $value;
    }

    /**
     * Download and re-encode one bounded image while pinning DNS and refusing redirects.
     */
    public function fetch(string $url, int $draftId): string
    {
        if (! self::url($url)) {
            throw new RuntimeException(trans('erosallure-import.image-host'));
        }

        $host = parse_url($url, PHP_URL_HOST);
        $ip = $this->publicAddress($host);
        $response = Http::connectTimeout(5)->timeout(15)->withHeaders(['Accept-Encoding' => 'identity'])
            ->withOptions(['allow_redirects' => false, 'stream' => true, 'read_timeout' => 5, 'curl' => [CURLOPT_RESOLVE => ["{$host}:443:{$ip}"]]])
            ->get($url);

        if (! $response->successful() || (int) $response->header('Content-Length') > 5242880) {
            throw new RuntimeException(trans('erosallure-import.image-failed'));
        }

        $stream = $response->toPsrResponse()->getBody();
        $bytes = '';
        $deadline = microtime(true) + 15;

        while (! $stream->eof()) {
            if (microtime(true) > $deadline) {
                $stream->close();

                throw new RuntimeException(trans('erosallure-import.image-failed'));
            }

            $bytes .= $stream->read(65536);

            if (strlen($bytes) > 5242880) {
                $stream->close();

                throw new RuntimeException(trans('erosallure-import.image-failed'));
            }
        }

        $size = @getimagesizefromstring($bytes);

        if (
            ! $size
            || ! in_array($size['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)
            || $size[0] * $size[1] > 20000000
        ) {
            throw new RuntimeException(trans('erosallure-import.image-failed'));
        }

        $path = 'aliexpress-imports/'.$draftId.'/'.hash('sha256', $url).'.webp';
        $temporary = tmpfile();

        if (! is_resource($temporary)) {
            throw new RuntimeException(trans('erosallure-import.image-failed'));
        }

        try {
            fwrite($temporary, $bytes);
            $upload = new UploadedFile(stream_get_meta_data($temporary)['uri'], 'image', $size['mime'], null, true);
            $encoded = image_manager()->fromUpload($upload)->toWebp()->toBytes();
            if (! Storage::disk('local')->put($path, $encoded)) {
                throw new RuntimeException(trans('erosallure-import.image-failed'));
            }
        } finally {
            fclose($temporary);
        }

        return $path;
    }

    /**
     * Reject private, reserved and unresolved destinations before opening the connection.
     */
    protected function publicAddress(string $host): string
    {
        $addresses = gethostbynamel($host) ?: [];

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $address;
            }
        }

        throw new RuntimeException(trans('erosallure-import.image-host'));
    }
}
