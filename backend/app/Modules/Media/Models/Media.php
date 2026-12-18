<?php

namespace App\Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Media extends Model
{
    protected $table = 'media';

    protected $guarded = ['id'];

    protected $hidden = ['disk', 'path'];

    protected $appends = ['url'];

    public function getUrlAttribute(): ?string
    {
        return $this->visibility === 'public' ? Storage::disk($this->disk)->url($this->path) : null;
    }
}
