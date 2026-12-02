<?php

namespace App\Modules\WorkItem\Enums;

/** Work categories from PRD §4. */
enum WorkItemCategory: string
{
    case Feature = 'feature';
    case BugFix = 'bug_fix';
    case Refactoring = 'refactoring';
    case Maintenance = 'maintenance';
    case Research = 'research';
    case Testing = 'testing';
    case Documentation = 'documentation';
    case Deployment = 'deployment';
    case Support = 'support';
}
