<?php

namespace App\ErosAllure\Import;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\Core\Eloquent\Repository;
use Webkul\Product\Contracts\Product;

class ImportRepository extends Repository
{
    /**
     * Resolve the installed catalog contract.
     */
    public function model(): string
    {
        return Product::class;
    }

    /**
     * Stage captures idempotently without replacing an existing draft or catalog product.
     */
    public function stage(array $rows, ?int $adminId): array
    {
        return DB::transaction(function () use ($rows, $adminId) {
            $result = [];

            foreach ($rows as $data) {
                $created = DB::table('ea_aliexpress_imports')->insertOrIgnore([
                    'source_id' => $data['source_id'], 'payload' => json_encode($data, JSON_THROW_ON_ERROR), 'media' => '{}',
                    'admin_id' => $adminId, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $existing = DB::table('ea_aliexpress_imports')->where('source_id', $data['source_id'])->lockForUpdate()->first();
                $id = $existing->id;

                if ($existing->product_id && ! $this->model->where('id', $existing->product_id)->exists()) {
                    $data['reviewed'] = false;
                    DB::table('ea_aliexpress_imports')->where('id', $id)->update([
                        'product_id' => null, 'state' => 'draft', 'revision' => $existing->revision + 1,
                        'payload' => json_encode($data, JSON_THROW_ON_ERROR), 'media' => '{}',
                        'error' => null, 'lock_token' => null, 'locked_until' => null, 'updated_at' => now(),
                    ]);
                    $created = true;
                }
                $result[] = ['already_present' => ! $created] + $this->draft($id);
            }

            return $result;
        });
    }

    /**
     * List recent drafts and history with server pagination.
     */
    public function listing(): array
    {
        $page = DB::table('ea_aliexpress_imports')->orderByDesc('updated_at')->orderByDesc('id')->paginate(20);
        $page->setCollection($page->getCollection()->map(fn ($row) => $this->decode($row)));

        return $page->toArray();
    }

    /**
     * Load one persisted draft or fail closed.
     */
    public function draft(int $id): array
    {
        $row = DB::table('ea_aliexpress_imports')->where('id', $id)->first();
        abort_unless($row, 404);

        return $this->decode($row);
    }

    /**
     * Save an edited draft using a revision check to prevent lost concurrent changes.
     */
    public function saveDraft(int $id, int $revision, array $data): array
    {
        return DB::transaction(function () use ($id, $revision, $data) {
            $row = DB::table('ea_aliexpress_imports')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404);
            $this->editable($row, $revision);
            abort_unless($row->source_id === $data['source_id'], 422);
            $media = array_intersect_key(json_decode($row->media, true), array_flip(app(Payload::class)->media($data)));
            DB::table('ea_aliexpress_imports')->where('id', $id)->update([
                'payload' => json_encode($data, JSON_THROW_ON_ERROR), 'media' => json_encode($media, JSON_THROW_ON_ERROR),
                'state' => 'draft', 'revision' => $revision + 1, 'error' => null, 'lock_token' => null, 'locked_until' => null, 'updated_at' => now(),
            ]);

            return $this->draft($id);
        });
    }

    /**
     * Download one image or atomically create the catalog product, keeping every request bounded and resumable.
     */
    public function step(int $id, int $revision): array
    {
        $token = (string) Str::uuid();
        $draft = DB::transaction(function () use ($id, $revision, $token) {
            $row = DB::table('ea_aliexpress_imports')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404);

            if ($row->product_id) {
                return $this->decode($row);
            }

            $this->editable($row, $revision);
            $data = json_decode($row->payload, true);
            app(Payload::class)->ready($data);
            DB::table('ea_aliexpress_imports')->where('id', $id)->update([
                'lock_token' => $token, 'locked_until' => now()->addMinutes(3), 'state' => 'processing', 'error' => null,
            ]);

            return $this->decode($row);
        });

        if ($draft['product_id']) {
            return $draft;
        }

        try {
            foreach (app(Payload::class)->media($draft['payload']) as $url) {
                if (! empty($draft['media'][$url]['path']) && Storage::disk('local')->exists($draft['media'][$url]['path'])) {
                    continue;
                }

                try {
                    $draft['media'][$url] = ['path' => app(ImageFetcher::class)->fetch($url, $id)];
                } catch (\RuntimeException $exception) {
                    throw ValidationException::withMessages(['images' => trans('erosallure-import.image-failed').' '.$url]);
                }
                DB::table('ea_aliexpress_imports')->where('id', $id)->where('lock_token', $token)->update([
                    'media' => json_encode($draft['media'], JSON_THROW_ON_ERROR), 'state' => 'draft',
                    'locked_until' => null, 'lock_token' => null, 'updated_at' => now(),
                ]);

                return $this->draft($id);
            }

            DB::transaction(function () use ($id, $token, $draft) {
                DB::table('ea_import_settings')->where('key', 'catalog_lock')->lockForUpdate()->first();
                $row = DB::table('ea_aliexpress_imports')->where('id', $id)->lockForUpdate()->first();
                abort_unless($row->lock_token === $token, 409);
                $productId = app(CatalogRepository::class)->import($draft['payload'], $draft['media']);
                DB::table('ea_aliexpress_imports')->where('id', $id)->update([
                    'product_id' => $productId, 'state' => 'imported', 'locked_until' => null, 'lock_token' => null, 'error' => null, 'updated_at' => now(),
                ]);
            });
            try {
                Storage::disk('local')->deleteDirectory('aliexpress-imports/'.$id);
            } catch (\Throwable $exception) {
                report($exception);
            }
        } catch (\Throwable $exception) {
            $message = $exception instanceof ValidationException ? implode(' ', $exception->validator->errors()->all()) : trans('erosallure-import.import-failed');
            DB::table('ea_aliexpress_imports')->where('id', $id)->where('lock_token', $token)->update([
                'state' => 'failed', 'error' => $message, 'locked_until' => null, 'lock_token' => null, 'updated_at' => now(),
            ]);

            if (! $exception instanceof ValidationException) {
                report($exception);
            }

            throw ValidationException::withMessages(['import' => $message]);
        }

        return $this->draft($id);
    }

    /**
     * Delete only unimported drafts and their temporary media.
     */
    public function discard(int $id, int $revision): void
    {
        DB::transaction(function () use ($id, $revision) {
            $row = DB::table('ea_aliexpress_imports')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404);
            $this->editable($row, $revision);
            DB::table('ea_aliexpress_imports')->where('id', $id)->delete();
        });
        Storage::disk('local')->deleteDirectory('aliexpress-imports/'.$id);
    }

    /**
     * Decode only the fields needed by the authenticated workspace.
     */
    protected function decode(object $row): array
    {
        $missing = $row->product_id && ! $this->model->where('id', $row->product_id)->exists();

        return [
            'id' => $row->id, 'source_id' => $row->source_id, 'payload' => json_decode($row->payload, true),
            'media' => json_decode($row->media, true), 'state' => $row->state, 'revision' => $row->revision,
            'product_id' => $row->product_id, 'product_missing' => $missing, 'error' => $row->error, 'updated_at' => $row->updated_at,
            'edit_url' => $row->product_id && ! $missing ? route('admin.catalog.products.edit', $row->product_id) : null,
        ];
    }

    /**
     * Protect imported history, active requests and newer revisions.
     */
    protected function editable(object $row, int $revision): void
    {
        if (
            $row->product_id
            || $row->revision !== $revision
            || ($row->locked_until && now()->lt($row->locked_until))
        ) {
            abort(409, trans('erosallure-import.conflict'));
        }
    }
}
