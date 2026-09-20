<?php

namespace Modules\Foundation\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use LogsActivity;

    protected $fillable = ['group', 'key', 'value', 'type'];

    /** Cast the raw stored string to its declared type. */
    public function typedValue(): mixed
    {
        return match ($this->type) {
            'bool'  => filter_var($this->value, FILTER_VALIDATE_BOOLEAN),
            'int'   => (int) $this->value,
            'json'  => json_decode($this->value ?? 'null', true),
            default => $this->value,
        };
    }

    public function activityLabel(): string
    {
        return "{$this->group}.{$this->key}";
    }
}
