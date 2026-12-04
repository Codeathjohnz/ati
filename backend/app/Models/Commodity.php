<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Commodity extends Model
{
    protected $fillable = ['name', 'description', 'sort_order'];

    public function courses(): HasMany
    {
        return $this->hasMany(TrainingCourse::class);
    }
}
