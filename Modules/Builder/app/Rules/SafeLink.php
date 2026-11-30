<?php

namespace Modules\Builder\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Builder\Support\SafeUrl;

/**
 * A link that may safely be printed into an href / iframe src.
 *
 * Blank is fine (pair it with `required` when it is mandatory); anything that
 * carries a script-capable scheme such as javascript: or data: is not.
 */
class SafeLink implements ValidationRule
{
    /**
     * @param  array<int,string>  $schemes
     */
    public function __construct(
        private readonly array $schemes = SafeUrl::LINK_SCHEMES,
        private readonly bool $allowRelative = true,
    ) {}

    /** Web addresses only: for the map embed and other <iframe> sources. */
    public static function embed(bool $allowRelative = false): self
    {
        return new self(SafeUrl::EMBED_SCHEMES, $allowRelative);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value)) {
            $fail('The :attribute must be text.');

            return;
        }

        if (! SafeUrl::isSafe($value, $this->schemes, $this->allowRelative)) {
            $fail($this->allowRelative
                ? 'The :attribute must be a web address (https://…), a mailto: or tel: link, a path starting with /, or a #anchor.'
                : 'The :attribute must be a web address starting with http:// or https://.');
        }
    }
}
