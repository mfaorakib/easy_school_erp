<?php

namespace Modules\Printing\Support;

/**
 * Flattens what a print form posted into hidden-input pairs, so the print page can offer
 * "Download PDF" as a one-click re-post of exactly the same request (a tick-list of 300 ids
 * would not fit a link).
 */
final class RepostFields
{
    /**
     * @param  array<string,mixed>  $input
     * @return list<array{0:string,1:string}>
     */
    public static function from(array $input): array
    {
        $out = [];
        self::walk($input, '', $out);

        return $out;
    }

    private static function walk(array $input, string $prefix, array &$out): void
    {
        foreach ($input as $key => $value) {
            if ($prefix === '' && in_array($key, ['_token', '_method', 'format'], true)) {
                continue;
            }
            $name = $prefix === '' ? (string) $key : $prefix.'['.$key.']';

            if (is_array($value)) {
                self::walk($value, $name, $out);
            } elseif (is_scalar($value)) {
                $out[] = [$name, (string) $value];
            }
        }
    }
}
