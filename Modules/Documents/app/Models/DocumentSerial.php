<?php

namespace Modules\Documents\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The printed serial number of one issued certificate/letter - see the migration
 * for why this is distinct from DocumentIssuance (the permanent official number).
 */
class DocumentSerial extends Model
{
    protected $fillable = [
        'serial_no', 'serial_year', 'serial_seq', 'generation_log_id',
        'certificate_template_id', 'holder_type', 'holder_id',
    ];
}
