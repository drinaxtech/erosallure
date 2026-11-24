<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Attribute\Repositories\AttributeOptionRepository;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Product\Repositories\ProductImageRepository;

/** A new-catalog importer; never mutates or deletes pre-existing products. */
final class ErosAllureCatalog20261124
{
    private const TABLE = 'ea_catalog_20261124_items';
    private const FAMILY = 'ea_catalog_20261124';
    private const MAX_OPTIONS = 9;
    private const STOCK = 2000;
    private array $attributes = [];
    private array $options = [];
    private $channel;
    private string $locale;
    private int $inventoryId;
    private int $familyId;
    private int $groupId;
    private float $profit;
    private array $approved = [];

    public static function price(float $cost, float $shipping, float $profit): float
    {
        if (!is_finite($cost) || !is_finite($shipping) || !is_finite($profit) || $cost <= 0 || $shipping < 0 || $profit < 0) {
            throw new RuntimeException('Invalid USD pricing inputs.');
        }
        $landed = $cost + $shipping;
        return ceil(max(($landed + 25 / 4 + $profit + 0.49) / (1 - 0.0349) + 5, 2.5 * $landed, $landed + 20) * 100 - 1e-8) / 100;
    }

    public function folder(): string
    {
        return database_path('data/erosallure_20261124');
    }

    public function manifest(): array
    {
        $m = json_decode(file_get_contents($this->folder().'/catalog.json'), true, 100, JSON_THROW_ON_ERROR);
        if (($m['source_count'] ?? null) !== 889 || count($m['products'] ?? []) !== 699) {
            throw new RuntimeException('Unexpected source or candidate count; refusing to import.');
        }
        return $m;
    }

    public function preflight(): array
    {
        $m = $this->manifest();
        foreach (['products' => ['id','sku','type','parent_id','attribute_family_id','supplier_url'], 'product_attribute_values' => ['product_id','attribute_id','text_value','float_value','integer_value','boolean_value'], 'product_images' => ['product_id','path','position','type'], 'category_translations' => ['category_id','locale','name'], 'attribute_group_mappings' => ['attribute_group_id','attribute_id','position']] as $table => $columns) {
            if (!Schema::hasColumns($table, $columns)) throw new RuntimeException('Unexpected schema: '.$table);
        }
        if (DB::getTablePrefix() !== 'tbl_') throw new RuntimeException('Expected tbl_ database prefix; verify your connection before importing.');
        if (config('filesystems.default') !== 'public') throw new RuntimeException('This package expects the public disk used by ProductImage::url().');
        $this->profit = (float) config('erosallure-catalog-import.desired_net_profit_usd', 5.0);
        if (!is_finite($this->profit) || $this->profit < 0) throw new RuntimeException('Invalid G configuration.');
        $this->channel = app(ChannelRepository::class)->findOneByField('code', config('erosallure-catalog-import.import_channel', 'default'));
        $this->locale = (string) config('erosallure-catalog-import.import_locale', 'en');
        if (!$this->channel || $this->channel->base_currency?->code !== 'USD' || !$this->channel->locales()->where('code', $this->locale)->exists()) throw new RuntimeException('Import channel must use USD and support configured locale.');
        $sources = $this->channel->inventory_sources()->where('status', 1);
        $sourceCode = config('erosallure-catalog-import.import_inventory_source');
        if ($sourceCode) $sources->where('code', $sourceCode);
        $source = $sources->first();
        if (!$source) throw new RuntimeException('No active inventory source for import channel.');
        $this->inventoryId = (int) $source->id;
        $approvalPath = $this->folder().'/approved-skus.txt';
        if (is_file($approvalPath)) $this->approved = array_fill_keys(array_filter(array_map('trim', file($approvalPath, FILE_IGNORE_NEW_LINES))), true);
        $categories = collect($m['products'])->pluck('category_name','category_id')->all();
        $root = DB::table('categories')->where('id', $this->channel->root_category_id)->first();
        if (!$root) throw new RuntimeException('Missing channel root category.');
        foreach ($categories as $id => $name) {
            $cat = DB::table('categories')->where('id', $id)->first();
            $actual = DB::table('category_translations')->where('category_id',$id)->where('locale',$this->locale)->value('name');
            if (!$cat || !$cat->status || $cat->_lft <= $root->_lft || $cat->_rgt >= $root->_rgt || mb_strtolower(trim((string)$actual)) !== mb_strtolower(trim($name))) {
                throw new RuntimeException("Category mapping mismatch: {$id} expected {$name}, actual {$actual}. Verify against your category CSV/DB.");
            }
        }
        $missing = []; $seen = []; $new = 0; $existing = 0;
        foreach ($m['products'] as $r) {
            if ($this->existing($r)) { $existing++; continue; }
            $new++;
            $this->validateRecord($r);
            $required = $r['gallery'];
            foreach ($r['variants'] as $v) if ($v['image']) $required[] = $v['image'];
            foreach (array_unique($required) as $image) {
                if (isset($seen[$image])) continue;
                $seen[$image] = true;
                if (!$this->validMedia($image)) $missing[] = $image;
            }
        }
        $result = ['candidate_products'=>count($m['products']), 'new_products'=>$new, 'existing_or_checkpointed'=>$existing, 'media_required'=>count($seen), 'missing_or_invalid_media'=>count($missing), 'first_missing'=>array_slice($missing,0,15), 'G'=>$this->profit, 'inventory_source_id'=>$this->inventoryId, 'category_ids_verified'=>count($categories)];
        if ($missing) {
            throw new RuntimeException('Preflight failed, no new products written: '.json_encode($result, JSON_UNESCAPED_SLASHES));
        }
        return $result;
    }

    private function validateRecord(array $r): void
    {
        if (!preg_match('/^AE-\d+$/D', $r['sku']) || empty($r['gallery']) || !$r['name'] || !$r['slug']) throw new RuntimeException('Invalid product: '.$r['sku']);
        self::price((float)$r['supplier_cost'], (float)$r['shipping_cost'], $this->profit);
        $enabled = [];
        $skus = [];
        foreach ($r['variants'] as $v) {
            if (isset($skus[$v['sku']])) throw new RuntimeException('Duplicate variant SKU: '.$v['sku']);
            $skus[$v['sku']] = true;
            foreach ($v['options'] as $code => $key) if ($v['enabled']) $enabled[$code][$key] = true;
        }
        foreach ($enabled as $values) if (count($values) > self::MAX_OPTIONS) throw new RuntimeException('Too many active options: '.$r['sku']);
    }

    private function existing(array $r): bool
    {
        return DB::table('products')->where('sku',$r['sku'])->exists()
            || DB::table('products')->whereNull('parent_id')->where('supplier_url',$r['supplier_url'])->exists()
            || (Schema::hasTable(self::TABLE) && DB::table(self::TABLE)->where('source_id',$r['source_id'])->whereIn('state',['imported','staged'])->exists());
    }

    private function validMedia(string $file): bool
    {
        if (!preg_match('/^[a-f0-9]{32}\.avif$/D',$file)) return false;
        $path = $this->folder().'/media/'.$file;
        if (!is_file($path) || filesize($path) > 12 * 1024 * 1024) return false;
        $size = @getimagesize($path);
        return $size && $size['mime'] === 'image/avif' && $size[0] >= 64 && $size[1] >= 64 && $size[0]*$size[1] <= 20000000;
    }

    public function run(): void
    {
        echo json_encode($this->preflight(), JSON_PRETTY_PRINT).PHP_EOL;
        $m = $this->manifest();
        $this->makeFamily();
        $repo = app(ProductRepository::class);
        $count = 0; $skipped = 0;
        foreach ($m['products'] as $r) {
            if ($this->existing($r)) { $skipped++; continue; }
            $created = [];
            try {
                DB::transaction(function () use ($r,$repo,&$created) {
                    if ($this->existing($r)) return;
                    $optionIds = []; $axisCodes = [];
                    foreach ($r['axes'] as $axis) {
                        $attribute = $this->attribute($axis);
                        $axisCodes[$axis['code']] = $attribute->code;
                        foreach ($axis['options'] as $o) $optionIds[$axis['code']][$o['key']] = $this->option($attribute,$o)->id;
                    }
                    $packaging = $this->packagingAttribute();
                    $status = empty($r['review']) || isset($this->approved[$r['sku']]);
                    if ($r['variant_mode'] !== 'simple' && !array_filter($r['variants'], fn($v)=>$v['enabled'])) $status = false;
                    $parent = $repo->create(['type'=>count($r['variants']) ? 'configurable':'simple','sku'=>$r['sku'],'attribute_family_id'=>$this->familyId,'supplier_url'=>$r['supplier_url']]);
                    $created[] = $parent->id;
                    $base = $this->values($r, $r['sku'], $r['name'], $r['slug'], (float)$r['supplier_cost'], $status, true);
                    $base[$packaging->code] = (bool)$r['discreet_packaging'];
                    foreach ($r['axes'] as $a) if (count($a['options']) === 1) $base[$axisCodes[$a['code']]] = $optionIds[$a['code']][$a['options'][0]['key']];
                    $parent = $repo->update($base,$parent->id);
                    $this->attachImages($parent,$r['gallery'],$r['name']);
                    if ($r['variants']) {
                        $usedCodes = array_keys($r['variants'][0]['options']);
                        $superIds = [];
                        foreach ($usedCodes as $code) $superIds[] = $this->attributes[$code]->id;
                        $parent->super_attributes()->syncWithoutDetaching($superIds);
                        foreach ($r['variants'] as $v) {
                            if (DB::table('products')->where('sku',$v['sku'])->exists()) throw new RuntimeException('Variant SKU already exists: '.$v['sku']);
                            $names = []; $attrs = [];
                            foreach ($v['options'] as $code => $key) {
                                $attrs[$axisCodes[$code]] = $optionIds[$code][$key];
                                foreach ($r['axes'] as $axis) if ($axis['code'] === $code) foreach ($axis['options'] as $o) if ($o['key'] === $key) $names[] = $o['label'];
                            }
                            $name = mb_substr($r['name'].' — '.implode(' / ',$names),0,250);
                            $child = $repo->create(['type'=>'simple','sku'=>$v['sku'],'parent_id'=>$parent->id,'attribute_family_id'=>$this->familyId,'supplier_url'=>$r['supplier_url'].'#source-option='.rawurlencode(implode('|',$v['options']))]);
                            $created[] = $child->id;
                            $cost = (float)($v['supplier_cost'] ?? $r['supplier_cost']);
                            $values = $this->values($r,$v['sku'],$name,mb_substr($r['slug'],0,120).'-'.strtolower(substr($v['sku'],-14)), $cost, $status && $v['enabled'],false);
                            // Missing supplier cost remains null in the EAV cost field; selling price uses explicit primary fallback.
                            $values['cost'] = $v['supplier_cost'];
                            $values[$packaging->code] = (bool)$r['discreet_packaging'];
                            $child = $repo->update(array_merge($values,$attrs),$child->id);
                            $this->attachImages($child,[$v['image'] ?: $r['gallery'][0]],$name);
                        }
                    }
                    DB::table(self::TABLE)->updateOrInsert(['source_id'=>$r['source_id']],['sku'=>$r['sku'],'product_id'=>$parent->id,'state'=>$status?'imported':'staged','child_count'=>count($r['variants']),'sale_price_usd'=>self::price((float)$r['supplier_cost'],(float)$r['shipping_cost'],$this->profit),'note'=>implode('; ',$r['review']),'updated_at'=>now()]);
                });
            } catch (\Throwable $e) {
                foreach ($created as $id) Storage::disk('public')->deleteDirectory('products/'.$id.'/ea-20261124');
                // An aborted product must not poison the in-process option cache.
                $this->attributes = []; $this->options = [];
                throw $e;
            }
            $count++;
            if ($count % 25 === 0) echo "ErosAllure: {$count} imported or staged, {$skipped} existing skipped".PHP_EOL;
        }
        // Related products: only new owned parents; never overwrite existing merchant relationships.
        foreach ($m['products'] as $r) {
            $owned = DB::table(self::TABLE)->where('source_id',$r['source_id'])->first();
            if (!$owned || $owned->state !== 'imported') continue;
            $p = $repo->find($owned->product_id);
            if (!$p) continue;
            $ids = DB::table(self::TABLE)->whereIn('sku',$r['related_skus'])->where('state','imported')->pluck('product_id')->filter()->all();
            if ($ids) $p->related_products()->syncWithoutDetaching($ids);
        }
        echo "New parents: {$count}; skipped existing: {$skipped}. Run full Bagisto indexer before publishing or regenerating sitemap.".PHP_EOL;
    }

    private function values(array $r,string $sku,string $name,string $slug,float $cost,bool $status,bool $parent): array
    {
        $short = htmlspecialchars($r['short_description'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        if ($r['discreet_packaging']) $short .= ' <span style="display:inline-block;border:1px solid currentColor;border-radius:4px;padding:3px 8px;font-weight:600">Discreet packaging</span>';
        return ['sku'=>$sku,'channel'=>$this->channel->code,'locale'=>$this->locale,'channels'=>[$this->channel->id],'categories'=>[$r['category_id']],'name'=>$name,'url_key'=>$slug,'short_description'=>$short,'description'=>$r['description'],'meta_title'=>$r['meta_title'],'meta_description'=>$r['meta_description'],'meta_keywords'=>$r['meta_keywords'],'price'=>self::price($cost,(float)$r['shipping_cost'],$this->profit),'cost'=>$cost,'weight'=>0,'status'=>(int)$status,'visible_individually'=>(int)$parent,'manage_stock'=>1,'guest_checkout'=>1,'inventories'=>[$this->inventoryId=>self::STOCK]];
    }

    private function makeFamily(): void
    {
        DB::transaction(function () {
            $family = DB::table('attribute_families')->where('code',self::FAMILY)->first();
            if (!$family) {
                $base = DB::table('attribute_families')->where('code','default')->first();
                if (!$base) throw new RuntimeException('Missing default attribute family.');
                $id = DB::table('attribute_families')->insertGetId(['code'=>self::FAMILY,'name'=>'ErosAllure catalog 2026-11-24']);
                foreach (DB::table('attribute_groups')->where('attribute_family_id',$base->id)->get() as $group) {
                    $values = (array)$group; unset($values['id']); $values['attribute_family_id']=$id;
                    $gid = DB::table('attribute_groups')->insertGetId($values);
                    foreach (DB::table('attribute_group_mappings')->where('attribute_group_id',$group->id)->get() as $m) {
                        DB::table('attribute_group_mappings')->insert(['attribute_group_id'=>$gid,'attribute_id'=>$m->attribute_id,'position'=>$m->position]);
                    }
                }
                $family = DB::table('attribute_families')->where('id',$id)->first();
            }
            $this->familyId = (int)$family->id;
            $group = DB::table('attribute_groups')->where('attribute_family_id',$this->familyId)->where('code','ea_batch_options')->first();
            $this->groupId = $group ? (int)$group->id : DB::table('attribute_groups')->insertGetId(['attribute_family_id'=>$this->familyId,'code'=>'ea_batch_options','name'=>'Catalog options','position'=>98,'column'=>1]);
        });
    }

    private function linkAttribute(int $id): void
    {
        $already = DB::table('attribute_group_mappings')->join('attribute_groups','attribute_groups.id','=','attribute_group_mappings.attribute_group_id')->where('attribute_groups.attribute_family_id',$this->familyId)->where('attribute_group_mappings.attribute_id',$id)->exists();
        if (!$already) DB::table('attribute_group_mappings')->insert(['attribute_group_id'=>$this->groupId,'attribute_id'=>$id,'position'=>(int)DB::table('attribute_group_mappings')->where('attribute_group_id',$this->groupId)->max('position')+1]);
    }

    private function attribute(array $axis)
    {
        $key = $axis['code'];
        if (isset($this->attributes[$key])) return $this->attributes[$key];
        $repo = app(AttributeRepository::class);
        $swatch = $key === 'color' ? 'color':'dropdown';
        $code = match($key) {'color_model'=>'ea_cv_color_option','size_us'=>'ea_cv_size_us','cup_size'=>'ea_cv_cup_size','diameter'=>'ea_cv_diameter','scent'=>'ea_cv_scent',default=>$key};
        $attribute = $repo->findOneByField('code',$code);
        $compatible = fn($a)=>$a && $a->type==='select' && $a->is_configurable && !$a->value_per_channel && !$a->value_per_locale && ($swatch==='color' ? $a->swatch_type==='color' : in_array($a->swatch_type,['dropdown','text',null,'']));
        if (!$compatible($attribute)) {
            $code = 'ea_20261124_'.substr($key,0,60);
            $attribute = $repo->findOneByField('code',$code);
            if ($attribute && !$compatible($attribute)) throw new RuntimeException('Conflicting option attribute: '.$code);
            if (!$attribute) {
                $attribute = $repo->create(['code'=>$code,'admin_name'=>$axis['label'],'type'=>'select','is_configurable'=>1,'is_required'=>0,'is_user_defined'=>1,'is_visible_on_front'=>1,'is_filterable'=>0,'swatch_type'=>$swatch,'value_per_locale'=>0,'value_per_channel'=>0,'position'=>20,$this->locale=>['name'=>$axis['label']]]);
            }
        }
        $this->linkAttribute($attribute->id);
        return $this->attributes[$key]=$attribute;
    }

    private function packagingAttribute()
    {
        if (isset($this->attributes['ea_discreet'])) return $this->attributes['ea_discreet'];
        $repo = app(AttributeRepository::class);
        $a = $repo->findOneByField('code','ea_20261124_discreet_packaging');
        if (!$a) $a=$repo->create(['code'=>'ea_20261124_discreet_packaging','admin_name'=>'Discreet packaging','type'=>'boolean','is_user_defined'=>1,'is_visible_on_front'=>0,'is_required'=>0,'is_configurable'=>0,'value_per_locale'=>0,'value_per_channel'=>0,'position'=>21,$this->locale=>['name'=>'Discreet packaging']]);
        if ($a->type!=='boolean') throw new RuntimeException('Packaging attribute conflict.');
        $this->linkAttribute($a->id);
        return $this->attributes['ea_discreet']=$a;
    }

    private function option($attribute,array $o)
    {
        $key = $attribute->id.'|'.mb_strtolower($o['label']);
        if (isset($this->options[$key])) return $this->options[$key];
        $existing = $attribute->options()->where('admin_name',$o['label'])->first();
        if ($existing) return $this->options[$key]=$existing;
        $data=['attribute_id'=>$attribute->id,'admin_name'=>$o['label'],'sort_order'=>(int)$attribute->options()->max('sort_order')+1,$this->locale=>['label'=>$o['label']]];
        if ($attribute->swatch_type==='color' && $o['swatch']) $data['swatch_value']=$o['swatch'];
        return $this->options[$key]=app(AttributeOptionRepository::class)->create($data);
    }

    private function attachImages($product,array $files,string $alt): void
    {
        $disk = Storage::disk('public');
        foreach (array_values(array_unique($files)) as $i=>$file) {
            if (!$this->validMedia($file)) throw new RuntimeException('Missing or invalid image: '.$file);
            $destination = 'products/'.$product->id.'/ea-20261124/'.$file;
            $stream = fopen($this->folder().'/media/'.$file,'rb');
            try { if (!$disk->put($destination,$stream)) throw new RuntimeException('Storage write failed: '.$destination); }
            finally { if (is_resource($stream)) fclose($stream); }
            app(ProductImageRepository::class)->create(['product_id'=>$product->id,'type'=>'images','position'=>$i+1,'path'=>$destination,$this->locale=>['alt_text'=>mb_substr($alt,0,250)]]);
        }
    }
}
