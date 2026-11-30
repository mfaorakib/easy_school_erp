<?php

namespace App\Core\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

/**
 * "Unique among live rows", run through Eloquent so the model's global scopes
 * apply: the academic-year scope (a class name only has to be unique within one
 * year) and soft deletes (a deleted row must not block re-using its name).
 * Laravel's stock `unique:table,column` rule queries the raw table and honours
 * neither, which is why duplicates of classes, sections and the like slipped
 * through while the stock rule was used elsewhere without complaint.
 */
class UniqueScoped implements ValidationRule
{
    /**
     * @param  class-string<Model>  $model
     * @param  int|null  $ignoreId  the row being edited, so an unchanged save passes
     */
    public function __construct(
        private readonly string $model,
        private readonly string $column,
        private readonly ?int $ignoreId = null,
        private readonly ?string $message = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = trim((string) $value);

        if ($value === '') {
            return;
        }

        $query = ($this->model)::query()->where($this->column, $value);

        if ($this->ignoreId !== null) {
            $query->whereKeyNot($this->ignoreId);
        }

        if ($query->exists()) {
            $fail($this->message ?? 'The :attribute has already been taken.');
        }
    }
}
