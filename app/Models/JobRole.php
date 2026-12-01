<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Rol del catálogo de roles del mercado TI (PLAN_RANKINGS.md, Bloque 12). */
class JobRole extends Model
{
    protected $table = 'job_roles';

    protected $fillable = [
        'slug', 'name', 'family', 'kind', 'career_id', 'career2_id', 'description', 'examples', 'rationale',
        'tech_position_ids', 'status', 'active', 'sort', 'review_note', 'reviewed_by', 'reviewed_at',
    ];

    protected $casts = [
        'tech_position_ids' => 'array',
        'active' => 'boolean',
        'reviewed_at' => 'datetime',
    ];

    public function scopeActive($q)
    {
        return $q->where('active', true);
    }
}
