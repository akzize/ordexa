import { Folder } from 'lucide-react';
import { projectColors, projectIcons } from '@/lib/projects';
import { cn } from '@/lib/utils';

export default function ProjectIcon({
    icon,
    color,
    className,
}: {
    icon: string | null;
    color: string | null;
    className?: string;
}) {
    const Icon = (icon && projectIcons[icon]) || Folder;

    return (
        <span
            aria-hidden="true"
            className={cn(
                'inline-flex size-7 shrink-0 items-center justify-center rounded-md',
                (color && projectColors[color]) ||
                    'bg-muted text-muted-foreground',
                className,
            )}
        >
            <Icon className="size-4" />
        </span>
    );
}
