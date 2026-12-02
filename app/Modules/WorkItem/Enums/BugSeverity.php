<?php

namespace App\Modules\WorkItem\Enums;

/** Bug severity (PRD §4), most severe first. */
enum BugSeverity: string
{
    case Critical = 'critical';
    case Major = 'major';
    case Minor = 'minor';
    case Trivial = 'trivial';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
