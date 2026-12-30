<?php

namespace App\Console\Commands;

use App\Models\Gallery;
use App\Services\ImageStore;
use Illuminate\Console\Command;

class GalleryThumbs extends Command
{
    protected $signature = 'gallery:thumbs';
    protected $description = 'Purono gallery chobi gulor jonno thumbnail banay (je gulor nei)';

    public function handle(): int
    {
        // Purono (default) client er chobi; baki client er chobi upload er somoy-i chhoto hoy
        \App\Support\Tenancy::set(\App\Models\Tenant::find(\App\Support\Tenancy::DEFAULT_ID));

        $n = 0;
        Gallery::whereNull('thumb_path')->each(function (Gallery $g) use (&$n) {
            if ($t = ImageStore::thumb($g->image_path)) {
                $g->update(['thumb_path' => $t]);
                $n++;
            }
        });
        $this->info("Thumbnails created: {$n}");

        return self::SUCCESS;
    }
}
