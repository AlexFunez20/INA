<?php

namespace App\Models\Concerns;

use App\Models\Regional;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait PerteneceARegional
{
    protected static function bootPerteneceARegional(): void
    {
        static::creating(function (Model $registro): void {
            $registro->regional_id ??= request()->attributes->get('regional_id')
                ?? Regional::query()->oldest('id')->value('id');
        });

        static::addGlobalScope('regional', function (Builder $query): void {
            $regional = request()->attributes->get('regional_id');
            if ($regional !== null) {
                $query->where($query->qualifyColumn('regional_id'), $regional);
            }
        });
    }
}
