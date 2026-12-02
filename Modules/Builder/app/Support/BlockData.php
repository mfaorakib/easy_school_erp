<?php

namespace Modules\Builder\Support;

use Illuminate\Validation\Rule;
use Modules\Builder\Rules\SafeLink;

/**
 * Turns whatever is in a block's `data` / `settings` JSON into something the
 * templates can print without thinking, and describes what the editor may
 * submit.
 *
 * Both jobs are driven by the field definitions in BlockType, so there is one
 * source of truth for "what is a Hero block":
 *
 *  - rules()      the validation rules for a save request (wrong type, too
 *                 long, unsafe link  =>  422, never a 500);
 *  - normalize()  coerces a stored payload to the declared shape. Used on save
 *                 (so only clean data is stored) and again on read (so a row
 *                 written before a rule existed, or by hand, still can't put a
 *                 script, an array-where-text-belongs or a javascript: link on
 *                 the public page).
 */
final class BlockData
{
    /** Marks a value that should be left out rather than stored. */
    private const DROP = "\0drop";

    private const MAX_ROWS = 50;

    /** Character limits by field type, unless the field declares its own `max`. */
    private const DEFAULT_MAX = [
        'text' => 500,
        'icon' => 32,
        'select' => 50,
        'textarea' => 5000,
        'richtext' => 100000,
        'image' => 2048,
        'url' => 2048,
        'email' => 255,
    ];

    /** Section style settings that are a pick from a fixed list. */
    public const SETTING_CHOICES = [
        'bg_type' => ['none', 'color', 'gradient', 'image'],
        'text_theme' => ['auto', 'light', 'dark'],
        'pad_y' => ['none', 'sm', 'md', 'lg', 'xl'],
        'width' => ['boxed', 'narrow', 'full'],
        'align' => ['left', 'center', 'right'],
    ];

    private const HEX_COLOR = '/^#(?:[0-9a-fA-F]{3}){1,2}$/';

    private const ANCHOR = '/^[A-Za-z][A-Za-z0-9_-]{0,63}$/';

    /** A background-image reference: no quotes, brackets, backslashes or whitespace - it ends up inside url('…'). */
    private const BG_IMAGE = '/^[^\x00-\x20\'"()\\\\]+$/';

    // ------------------------------------------------------------ Read / store

    /** @return array<string,mixed> */
    public static function normalize(string $type, mixed $data): array
    {
        if (! is_array($data)) {
            return [];
        }

        $out = [];

        foreach (BlockType::fields($type) as $field) {
            $key = $field['key'];

            if (! array_key_exists($key, $data)) {
                continue;
            }

            if (($field['type'] ?? 'text') === 'repeater') {
                $out[$key] = self::rows($field, $data[$key]);

                continue;
            }

            $value = self::scalar($field, $data[$key]);

            if ($value !== self::DROP) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /** @return array<string,mixed> */
    public static function normalizeSettings(mixed $settings): array
    {
        if (! is_array($settings)) {
            return [];
        }

        $out = [];

        foreach (self::SETTING_CHOICES as $key => $choices) {
            if (isset($settings[$key]) && is_string($settings[$key]) && in_array($settings[$key], $choices, true)) {
                $out[$key] = $settings[$key];
            }
        }

        foreach (['bg_color', 'bg_color2', 'text_color'] as $key) {
            if (isset($settings[$key]) && is_string($settings[$key]) && preg_match(self::HEX_COLOR, $settings[$key]) === 1) {
                $out[$key] = $settings[$key];
            }
        }

        if (isset($settings['bg_image']) && is_string($settings['bg_image'])
            && preg_match(self::BG_IMAGE, $settings['bg_image']) === 1
            && SafeUrl::isSafe($settings['bg_image'], SafeUrl::EMBED_SCHEMES)) {
            $out['bg_image'] = $settings['bg_image'];
        }

        if (isset($settings['overlay']) && is_numeric($settings['overlay'])) {
            $out['overlay'] = max(0.0, min(0.8, (float) $settings['overlay']));
        }

        if (isset($settings['anchor']) && is_string($settings['anchor']) && preg_match(self::ANCHOR, $settings['anchor']) === 1) {
            $out['anchor'] = $settings['anchor'];
        }

        if (isset($settings['soft']) && filter_var($settings['soft'], FILTER_VALIDATE_BOOL)) {
            $out['soft'] = true;
        }

        return $out;
    }

    private static function scalar(array $field, mixed $value): mixed
    {
        $kind = $field['type'] ?? 'text';

        if ($kind === 'toggle') {
            return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? false;
        }

        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if ($value !== null && ! is_string($value)) {
            return self::DROP; // an array, or a bool, where text belongs
        }

        if ($kind === 'url') {
            if ($value === null || trim($value) === '') {
                return self::DROP; // so the template's own default ('#') applies
            }

            return match ($field['scheme'] ?? 'link') {
                'web' => SafeUrl::isSafe($value, SafeUrl::EMBED_SCHEMES, false) ? trim($value) : '',
                'media' => SafeUrl::isSafe($value, SafeUrl::EMBED_SCHEMES) ? trim($value) : '',
                default => SafeUrl::isSafe($value) ? trim($value) : '#',
            };
        }

        if ($value === null) {
            return null;
        }

        return match ($kind) {
            // Printed into a mailto: link, so only a real address may stay.
            'email' => filter_var(trim($value), FILTER_VALIDATE_EMAIL) ? trim($value) : '',
            'select' => in_array($value, self::optionKeys($field), true) ? $value : self::DROP,
            'richtext' => RichText::clean($value),
            default => $value,
        };
    }

    /** @return array<int,array<string,mixed>> */
    private static function rows(array $field, mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        $subfields = $field['subfields'] ?? [];
        $out = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $clean = [];

            foreach ($subfields as $sub) {
                if (! array_key_exists($sub['key'], $row)) {
                    continue;
                }

                $value = self::scalar($sub, $row[$sub['key']]);

                if ($value !== self::DROP) {
                    $clean[$sub['key']] = $value;
                }
            }

            if (self::isBlankRow($subfields, $clean)) {
                continue;
            }

            $out[] = $clean;

            if (count($out) >= self::MAX_ROWS) {
                break;
            }
        }

        return $out;
    }

    /**
     * A row is blank when none of its *content* fields has anything in it.
     * Selects and toggles don't count: a select always submits its default
     * ("Primary"), so counting it would make every spare row look filled in.
     */
    private static function isBlankRow(array $subfields, array $row): bool
    {
        foreach ($subfields as $sub) {
            if (in_array($sub['type'] ?? 'text', ['select', 'toggle'], true)) {
                continue;
            }

            $value = $row[$sub['key']] ?? null;

            if ($value !== null && $value !== '') {
                return false;
            }
        }

        return true;
    }

    /** @return array<int,string> */
    private static function optionKeys(array $field): array
    {
        return array_map('strval', array_keys($field['options'] ?? []));
    }

    // -------------------------------------------------------------- Validation

    /**
     * Validation rules + attribute labels for saving a block of this type.
     *
     * @return array{0: array<string,mixed>, 1: array<string,string>}
     */
    public static function rules(string $type): array
    {
        $rules = ['data' => ['nullable', 'array'], 'is_visible' => ['nullable', 'boolean']];
        $attributes = [];

        foreach (BlockType::fields($type) as $field) {
            $key = 'data.'.$field['key'];

            if (($field['type'] ?? 'text') === 'repeater') {
                $rules[$key] = ['nullable', 'array', 'max:'.self::MAX_ROWS];
                $rules[$key.'.*'] = ['nullable', 'array'];
                $attributes[$key] = $field['label'];

                foreach ($field['subfields'] ?? [] as $sub) {
                    $rules[$key.'.*.'.$sub['key']] = self::fieldRules($sub);
                    $attributes[$key.'.*.'.$sub['key']] = $sub['label'];
                }

                continue;
            }

            $rules[$key] = self::fieldRules($field);
            $attributes[$key] = $field['label'];
        }

        $rules['settings'] = ['nullable', 'array'];

        foreach (self::SETTING_CHOICES as $key => $choices) {
            $rules['settings.'.$key] = ['nullable', Rule::in($choices)];
        }

        foreach (['bg_color', 'bg_color2', 'text_color'] as $key) {
            $rules['settings.'.$key] = ['nullable', 'regex:'.self::HEX_COLOR];
        }

        $rules['settings.bg_image'] = ['nullable', 'string', 'max:2048', 'regex:'.self::BG_IMAGE, new SafeLink(SafeUrl::EMBED_SCHEMES)];
        $rules['settings.overlay'] = ['nullable', 'numeric', 'between:0,0.8'];
        $rules['settings.anchor'] = ['nullable', 'regex:'.self::ANCHOR];
        $rules['settings.soft'] = ['nullable', 'boolean'];

        $attributes += [
            'settings.bg_color' => 'Background colour',
            'settings.bg_color2' => 'Background colour 2',
            'settings.text_color' => 'Text colour',
            'settings.bg_image' => 'Background image',
            'settings.anchor' => 'Anchor id',
            'settings.overlay' => 'Overlay',
        ];

        return [$rules, $attributes];
    }

    /** @return array<int,mixed> */
    private static function fieldRules(array $field): array
    {
        $kind = $field['type'] ?? 'text';

        if ($kind === 'toggle') {
            return ['nullable', 'boolean'];
        }

        if ($kind === 'select') {
            return ['nullable', Rule::in(self::optionKeys($field))];
        }

        $rules = ['nullable', 'string', 'max:'.($field['max'] ?? self::DEFAULT_MAX[$kind] ?? 500)];

        if ($kind === 'email') {
            $rules[] = 'email';
        }

        if ($kind === 'url') {
            $rules[] = match ($field['scheme'] ?? 'link') {
                'web' => SafeLink::embed(false),
                'media' => SafeLink::embed(true),
                default => new SafeLink,
            };
        }

        return $rules;
    }
}
