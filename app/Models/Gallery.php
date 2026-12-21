<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Gallery extends Model
{
    protected $fillable = ['title', 'image_path', 'thumb_path'];

    protected $appends = ['url', 'thumb_url'];

    protected static function booted(): void
    {
        // admin e add/edit/delete korle public page e shathe shathe update dekhabe
        $forget = function () {
            Cache::forget('home.gallery');
            for ($p = 1; $p <= 30; $p++) {
                Cache::forget('public.gallery.p' . $p);
            }
        };
        static::saved($forget);
        static::deleted($forget);
    }

    public function getUrlAttribute()
    {
        return asset('storage/' . $this->image_path);
    }

    /** grid e chhoto thumbnail, na thakle boro chobi */
    public function getThumbUrlAttribute()
    {
        return asset('storage/' . ($this->thumb_path ?: $this->image_path));
    }
}
