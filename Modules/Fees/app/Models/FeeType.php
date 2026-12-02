<?php

namespace Modules\Fees\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class FeeType extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    protected $fillable = ['name', 'code', 'description', 'is_active', 'academic_year_id'];

    protected $casts = ['is_active' => 'boolean'];

    public function masters(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(FeeMaster::class, 'fee_type_id');
    }
}
