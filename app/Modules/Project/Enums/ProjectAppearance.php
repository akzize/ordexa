<?php

namespace App\Modules\Project\Enums;

/**
 * Allowlisted icons and colours. The frontend maps each key to a Lucide icon or a
 * palette class, so stored values never become arbitrary class names or URLs.
 */
final class ProjectAppearance
{
    public const ICONS = ['folder', 'rocket', 'code', 'book', 'briefcase', 'globe', 'server', 'smartphone', 'wrench', 'flask'];

    public const COLORS = ['slate', 'red', 'orange', 'amber', 'green', 'teal', 'blue', 'indigo', 'violet', 'pink'];
}
