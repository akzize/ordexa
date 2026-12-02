<?php

namespace App\Modules\WorkItem\Enums;

enum StatusCategory: string
{
    case Todo = 'todo';
    case InProgress = 'in_progress';
    case Done = 'done';
}
