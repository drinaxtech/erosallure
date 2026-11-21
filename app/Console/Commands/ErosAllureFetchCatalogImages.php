<?php

namespace App\Console\Commands;

use App\ErosAllure\Catalog\CatalogMigrationImporter;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ErosAllureFetchCatalogImages extends Command
{
    /** Download product-media URLs from the saved evidence into Bagisto's LOCAL public disk. */
    protected $signature = 'erosallure:fetch-catalog-images
        {--start=0 : Number of products to skip in the prepared catalog}
        {--limit=0 : Maximum products to process; 0 means all remaining products}
        {--max-images=5 : Maximum image URLs per product}
        {--verify : Verify existing WebP images rather than trusting the file name}';

    /** Explain the bounded, resumable transfer before catalog migration. */
    protected $description = 'Fetch evidence-listed product photos to local WebP files; no storefront hotlinks.';

    /** Fetch supplier media only; never request live product pages. */
    public function handle(CatalogMigrationImporter $catalog): int
    {
        if (config('filesystems.default') !== 'public') {
            $this->error('Please configure FILESYSTEM_DISK=public before downloading media.');

            return self::FAILURE;
        }

        $products = $catalog->catalog();
        $start = max(0, (int) $this->option('start'));
        $limit = max(0, (int) $this->option('limit'));
        $maxImages = min(5, max(1, (int) $this->option('max-images')));
        $slice = array_slice($products, $start, $limit ?: null);
        $failed = [];
        $saved = 0;
        $already = 0;

        foreach ($slice as $index => $record) {
            foreach (array_slice($record['images'], 0, $maxImages) as $indexImage => $url) {
                $path = $catalog->sourceImagePath($record['source_id'], $indexImage + 1);
                $disk = Storage::disk('public');

                if ($disk->exists($path) && (! $this->option('verify') || $this->validImage($disk->get($path)))) {
                    $already++;

                    continue;
                }

                try {
                    $bytes = $this->downloadWebp($url);
                    if (! $disk->put($path, $bytes)) {
                        throw new RuntimeException('Failed to save media to public storage.');
                    }
                    $saved++;
                } catch (\Throwable $exception) {
                    $failed[] = [$record['sku'], $indexImage + 1, $exception->getMessage()];
                    $this->warn($record['sku'].' photo '.($indexImage + 1).': '.$exception->getMessage());
                }
            }

            if (($index + 1) % 10 === 0) {
                $this->info('Products processed: '.($index + 1).'/'.count($slice).' | Saved: '.$saved.' | Existing: '.$already.' | Failed: '.count($failed));
            }
        }

        $this->info('Media transfer: '.$saved.' saved; '.$already.' already present; '.count($failed).' failures.');

        if ($failed) {
            $report = storage_path('logs/erosallure-catalog-image-failures.json');
            file_put_contents($report, json_encode($failed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $this->warn('Failed media report: '.$report.' — rerun this command to retry.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** Pin the trusted CDN to a public IPv4 address and reject redirects and oversized files. */
    protected function downloadWebp(string $url): string
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (strlen($url) > 2048 || ($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || ! preg_match('/(?:^|\.)(?:aliexpress-media\.com|alicdn\.com)$/', $host)) {
            throw new RuntimeException('Refused an untrusted product image URL.');
        }

        $ips = gethostbynamel($host) ?: [];
        $publicIp = null;

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                $publicIp = $ip;
                break;
            }
        }

        if (! $publicIp) {
            throw new RuntimeException('CDN DNS has no reachable public IPv4 address.');
        }

        $response = Http::connectTimeout(7)->timeout(25)
            ->withHeaders(['Accept-Encoding' => 'identity', 'Accept' => 'image/jpeg,image/png,image/webp'])
            ->withOptions(['allow_redirects' => false, 'stream' => true, 'read_timeout' => 10, 'curl' => [
                CURLOPT_RESOLVE => ["{$host}:443:{$publicIp}"],
            ]])->get($url);

        if (! $response->successful() || (int) $response->header('Content-Length') > 8 * 1024 * 1024) {
            throw new RuntimeException('CDN returned an error or a file larger than 8 MB.');
        }

        $stream = $response->toPsrResponse()->getBody();
        $bytes = '';
        $deadline = microtime(true) + 25;

        while (! $stream->eof()) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Image download exceeded timeout.');
            }
            $bytes .= $stream->read(65536);
            if (strlen($bytes) > 8 * 1024 * 1024) {
                throw new RuntimeException('Image exceeded download limit.');
            }
        }

        if (! $this->validImage($bytes)) {
            throw new RuntimeException('Image is missing, invalid, or exceeds the pixel limit.');
        }

        $temporary = tmpfile();

        if (! is_resource($temporary)) {
            throw new RuntimeException('Temporary image file could not be created.');
        }

        try {
            fwrite($temporary, $bytes);
            $metadata = getimagesizefromstring($bytes);
            $uploaded = new UploadedFile(stream_get_meta_data($temporary)['uri'], 'supplier-image', $metadata['mime'], null, true);

            return image_manager()->fromUpload($uploaded)->toWebp()->toBytes();
        } finally {
            fclose($temporary);
        }
    }

    /** Confirm genuine raster bytes before accepting a cached image. */
    protected function validImage(string $bytes): bool
    {
        $size = @getimagesizefromstring($bytes);

        return (bool) $size && in_array($size['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)
            && $size[0] * $size[1] <= 20000000;
    }
}
