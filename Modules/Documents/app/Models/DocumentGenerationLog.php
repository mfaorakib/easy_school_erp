<?php

namespace Modules\Documents\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An append-only record of one "generate" action (ID card or certificate batch) — see the migration for why this is distinct from DocumentIssuance. */
class DocumentGenerationLog extends Model
{
    public const TYPE_ID_CARD = 'id_card';

    public const TYPE_CERTIFICATE = 'certificate';

    protected $fillable = [
        'document_type', 'template_id', 'holder_type', 'holder_ids',
        'holder_count', 'generated_by', 'generated_at',
    ];

    protected $casts = [
        'holder_ids' => 'array',
        'generated_at' => 'datetime',
    ];

    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function template(): BelongsTo
    {
        // withTrashed(): a history row must still name a template that has since been trashed.
        return $this->document_type === self::TYPE_ID_CARD
            ? $this->belongsTo(IdCardTemplate::class, 'template_id')->withTrashed()
            : $this->belongsTo(CertificateTemplate::class, 'template_id')->withTrashed();
    }
}
