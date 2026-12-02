import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

export type Option<T extends string> = {
    value: T;
    label: string;
    icon?: LucideIcon;
    lang?: string;
};

/**
 * Segmented single-choice control. Each option is a toggle button announcing its
 * pressed state; the group is labelled for screen readers.
 */
export default function OptionTabs<T extends string>({
    label,
    value,
    options,
    onChange,
    className,
}: {
    label: string;
    value: T;
    options: Option<T>[];
    onChange: (value: T) => void;
    className?: string;
}) {
    return (
        <div
            role="group"
            aria-label={label}
            className={cn(
                'inline-flex gap-1 rounded-lg bg-neutral-100 p-1 dark:bg-neutral-800',
                className,
            )}
        >
            {options.map((option) => (
                <button
                    key={option.value}
                    type="button"
                    lang={option.lang}
                    aria-pressed={value === option.value}
                    onClick={() => onChange(option.value)}
                    className={cn(
                        'flex items-center rounded-md px-3.5 py-1.5 text-sm transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                        value === option.value
                            ? 'bg-white shadow-xs dark:bg-neutral-700 dark:text-neutral-100'
                            : 'text-neutral-500 hover:bg-neutral-200/60 hover:text-black dark:text-neutral-400 dark:hover:bg-neutral-700/60',
                    )}
                >
                    {option.icon && (
                        <option.icon
                            className="mr-1.5 -ml-1 h-4 w-4"
                            aria-hidden="true"
                        />
                    )}
                    {option.label}
                </button>
            ))}
        </div>
    );
}
