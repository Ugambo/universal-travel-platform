<?php

namespace App\Modules\Flights\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Global reference data (not tenant-owned): airports with scheduled service. */
class Airport extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['is_major' => 'boolean'];
    }

    public function scopeMatching(Builder $query, string $term): Builder
    {
        $term = trim($term);
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term).'%';

        return $query->where(function (Builder $q) use ($term, $like) {
            $q->where('iata', strtoupper($term))->orWhere('city', 'like', $like)->orWhere('name', 'like', $like)
                ->orWhere('name', 'like', '% '.$like);
        })->orderByRaw('iata = ? desc', [strtoupper($term)])->orderByDesc('is_major')->orderBy('city');
    }

    public function label(): string
    {
        return ($this->city ?: $this->name)." ({$this->iata})";
    }

    public function toSummary(): array
    {
        return ['iata' => $this->iata, 'name' => $this->name, 'city' => $this->city, 'country_code' => $this->country_code];
    }
}
