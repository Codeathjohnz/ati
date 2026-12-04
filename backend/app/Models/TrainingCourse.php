<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A course in a commodity's competency standard; each TrainingProgram is one batch of a course. */
class TrainingCourse extends Model
{
    protected $fillable = ['commodity_id', 'name', 'chain_level', 'is_required', 'sort_order'];

    protected $casts = ['is_required' => 'boolean'];

    public function commodity(): BelongsTo
    {
        return $this->belongsTo(Commodity::class);
    }

    public function programs(): HasMany
    {
        return $this->hasMany(TrainingProgram::class);
    }
}
