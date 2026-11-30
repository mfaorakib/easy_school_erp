<?php

namespace Modules\Foundation\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use LogsActivity;

    protected $fillable = ['group', 'key', 'value', 'type'];

    /** Keys whose value is a credential and must never be copied into the activity log. */
    private const SECRET_KEY = '/(api_?key|pass(word|wd)?|secret|token|private)/i';

    /**
     * An update to an API key or SMTP/SMS password used to write the new secret in
     * plain text into the Activity Log, where anyone allowed to read the log could
     * see it. For those keys only the non-value columns are tracked, so nothing is
     * logged for a pure value change.
     */
    public function activityLoggableFillable(): array
    {
        return preg_match(self::SECRET_KEY, (string) $this->key)
            ? ['group', 'key', 'type']
            : $this->getFillable();
    }

    /** Cast the raw stored string to its declared type. */
    public function typedValue(): mixed
    {
        return match ($this->type) {
            'bool' => filter_var($this->value, FILTER_VALIDATE_BOOLEAN),
            'int' => (int) $this->value,
            'json' => json_decode($this->value ?? 'null', true),
            default => $this->value,
        };
    }

    public function activityLabel(): string
    {
        return "{$this->group}.{$this->key}";
    }
}
