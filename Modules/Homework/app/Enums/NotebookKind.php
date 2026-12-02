<?php

namespace Modules\Homework\Enums;

/** What was looked through when a teacher checked a class's notebooks (copies). */
enum NotebookKind: string
{
    case Classwork = 'classwork';
    case Homework = 'homework';
    case Exercise = 'exercise';
    case Lab = 'lab';
    case Other = 'other';

    public function label(): string
    {
        return __('p7.kind_'.$this->value);
    }

    /** @return array<string,string> value => translated label, for a select. */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->label();
        }

        return $out;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
