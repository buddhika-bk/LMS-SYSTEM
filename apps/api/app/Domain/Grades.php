<?php

namespace App\Domain;

/** The grades this system teaches. The web app's copy is GRADES in web/src/api.ts. */
final class Grades
{
    public const ALL = [9, 10, 11];

    /** Validation rule for a grade field. */
    public static function rule(): string
    {
        return 'integer|in:'.implode(',', self::ALL);
    }
}
