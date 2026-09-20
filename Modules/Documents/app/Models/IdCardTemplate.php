<?php

namespace Modules\Documents\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A designable ID-card template. Not year-scoped. */
class IdCardTemplate extends Model
{
    use SoftDeletes, LogsActivity;

    public const HOLDER_STUDENT = 'student';
    public const HOLDER_STAFF = 'staff';

    /** Optional detail rows a template may print on the FRONT. */
    public const AVAILABLE_FIELDS = ['roll', 'blood_group', 'phone', 'address', 'dob', 'session', 'department'];

    /** Optional detail rows a template may print on the BACK — deliberately a different set: front is identity-at-a-glance, back is the fuller reference/contact info. */
    public const AVAILABLE_BACK_FIELDS = [
        'permanent_address', 'guardian_name', 'guardian_phone', 'email',
        'national_id_no', 'blood_group', 'dob', 'session', 'department', 'joining_date',
    ];

    protected $fillable = [
        'name', 'holder_type', 'title', 'background_color', 'text_color',
        'logo_path', 'background_image_path', 'signature_path', 'signature_label',
        'fields', 'footer_text', 'orientation', 'is_active',
        'back_enabled', 'back_title', 'back_background_color', 'back_text_color',
        'back_fields', 'back_note', 'back_footer_text',
    ];

    protected $casts = [
        'fields'       => 'array',
        'back_fields'  => 'array',
        'is_active'    => 'boolean',
        'back_enabled' => 'boolean',
    ];

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function showsField(string $key): bool
    {
        return in_array($key, (array) $this->fields, true);
    }

    public function showsBackField(string $key): bool
    {
        return in_array($key, (array) $this->back_fields, true);
    }

    /** Skip image paths in the change diff — only note that a template was edited. */
    public function activityLoggableFillable(): array
    {
        return array_diff($this->getFillable(), ['logo_path', 'background_image_path', 'signature_path']);
    }
}
