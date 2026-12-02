<?php

namespace App\Modules\WorkItem\Enums;

enum WorkItemPriority: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Urgent = 'urgent';
}
