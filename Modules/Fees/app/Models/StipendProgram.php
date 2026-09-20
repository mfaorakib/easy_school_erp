<?php

namespace Modules\Fees\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A stipend/scholarship scheme the school disburses under (government
 * "উপবৃত্তি", a trust fund, the school's own award).
 *
 * Not year-scoped: the programme itself spans years, while each student's
 * entitlement under it (StipendAward) is per academic year.
 */
class StipendProgram extends Model
{
    use LogsActivity, SoftDeletes;

    public const SOURCES = ['government', 'trust', 'school', 'other'];

    protected $fillable = [
        'name', 'code', 'source', 'funder', 'default_amount', 'description', 'is_active',
    ];

    protected $casts = [
        'default_amount' => 'decimal:2',
        'is_active'      => 'boolean',
    ];

    public function awards(): HasMany
    {
        return $this->hasMany(StipendAward::class, 'stipend_program_id');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
}
