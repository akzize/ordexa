<?php

namespace App\Modules\Project\Enums;

/**
 * Per-project modules selected for the MVP (PRD §3). Repository links and meetings
 * join with N04/N05.
 */
enum ProjectModule: string
{
    case Tasks = 'tasks';
    case Bugs = 'bugs';
    case Docs = 'docs';
    case Reports = 'reports';
    case Time = 'time';
    case Files = 'files';
    case Activity = 'activity';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
