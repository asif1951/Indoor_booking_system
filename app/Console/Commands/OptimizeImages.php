<?php

namespace App\Console\Commands;

use App\Models\Gallery;
use App\Models\Setting;
use App\Services\ImageStore;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Purono (age upload kora) boro chobi gulo WebP te compress kore, DB path update kore, purono file muche dey.
 * Chalate: php artisan images:optimize   (age dekhte: --dry)
 */
class OptimizeImages extends Command
{
    protected $signature = 'images:optimize {--dry : Shudhu dekhabe, kichu bodlabe na} {--prune : DB te nai emon (orphan) file settings/gallery folder theke muche felo}';
    protected $description = 'Compress existing uploaded images (settings + gallery) to WebP and delete the originals';

    public function handle(): int
    {
        // Purono (default) client er chobi; baki client er chobi upload er somoy-i chhoto hoy
        \App\Support\Tenancy::set(\App\Models\Tenant::find(\App\Support\Tenancy::DEFAULT_ID));

        $before = $after = 0;
        $disk   = Storage::disk('public');

        $jobs = [];
        foreach (['logo' => [600, 80], 'hero_image' => [1920, 400], 'about_image' => [1400, 300], 'featured_venue_image' => [1400, 300]] as $key => [$w, $kb]) {
            $row = Setting::where('key', $key)->first();
            if ($row && $row->value) {
                $jobs[] = [$key, $row->value, 'settings', $w, $kb, fn ($new) => $row->update(['value' => $new])];
            }
        }
        foreach (Gallery::all() as $g) {
            $jobs[] = ['gallery#' . $g->id, $g->image_path, 'gallery', 1600, 350, fn ($new) => $g->update(['image_path' => $new])];
        }

        foreach ($jobs as [$label, $path, $dir, $w, $kb, $save]) {
            if (! $disk->exists($path)) {
                $this->warn("$label: file missing ($path), skipped");
                continue;
            }

            $size = $disk->size($path);
            $before += $size;

            // already chhoto WebP hole chhere dao
            if (str_ends_with($path, '.webp') && $size <= $kb * 1024) {
                $after += $size;
                $this->line(sprintf('%-24s already small (%d KB)', $label, $size / 1024));
                continue;
            }

            if ($this->option('dry')) {
                $after += $size;
                $this->line(sprintf('%-24s %d KB would be compressed', $label, $size / 1024));
                continue;
            }

            $file = new UploadedFile($disk->path($path), basename($path), null, null, true);
            $new  = ImageStore::store($file, $dir, $w, $kb);

            if ($new === $path || ! str_ends_with($new, '.webp') || ! $disk->exists($new)) {
                if ($new !== $path && $disk->exists($new)) {
                    $disk->delete($new); // fallback copy, rakhbo na
                }
                $this->warn("$label: could not compress, left as is");
                $after += $size;
                continue;
            }

            // notun file boro/soman hole purono ta-i thak
            if ($disk->size($new) >= $size) {
                $disk->delete($new);
                $after += $size;
                $this->line(sprintf('%-24s already optimal (%d KB)', $label, $size / 1024));
                continue;
            }

            $save($new);
            ImageStore::delete($path);
            $after += $disk->size($new);
            $this->info(sprintf('%-24s %d KB -> %d KB', $label, $size / 1024, $disk->size($new) / 1024));
        }

        if ($this->option('prune')) {
            $this->prune($disk, (bool) $this->option('dry'));
        }

        Cache::forget(\App\Support\Tenancy::key('all_settings'));
        Cache::forget(\App\Support\Tenancy::key('footer_settings'));

        $this->line(sprintf('Total: %.2f MB -> %.2f MB', $before / 1048576, $after / 1048576));

        return self::SUCCESS;
    }

    /** settings/ ar gallery/ folder e ja DB te reference nei (purono replace / delete er osto file) */
    private function prune($disk, bool $dry): void
    {
        $keep = Setting::whereNotNull('value')->pluck('value')
            ->merge(Gallery::pluck('image_path'))
            ->filter(fn ($v) => is_string($v) && $v !== '')
            ->all();

        $freed = 0;
        foreach (['settings', 'gallery'] as $dir) {
            foreach ($disk->files($dir) as $f) {
                // kono Setting value e (even JSON er bhitor) naam thakle rakho
                $used = in_array($f, $keep, true) || collect($keep)->contains(fn ($v) => str_contains($v, basename($f)));
                if ($used) {
                    continue;
                }
                $freed += $disk->size($f);
                if (! $dry) {
                    $disk->delete($f);
                }
                $this->line(($dry ? 'would delete ' : 'deleted ') . $f);
            }
        }
        $this->info(sprintf('Orphans %s: %.2f MB', $dry ? 'found' : 'freed', $freed / 1048576));
    }
}
