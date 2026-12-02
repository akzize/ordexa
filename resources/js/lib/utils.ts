import type { InertiaLinkProps } from '@inertiajs/react';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { extendTailwindMerge } from 'tailwind-merge';

/**
 * The design-system type scale (app.css `--text-*`) are font sizes; without this,
 * tailwind-merge reads `text-label-sm` as a colour and drops it next to `text-primary`.
 */
const twMerge = extendTailwindMerge({
    extend: {
        theme: {
            text: [
                'display-lg',
                'display-lg-mobile',
                'headline-lg',
                'headline-md',
                'title-lg',
                'title-md',
                'body-lg',
                'body-md',
                'body-sm',
                'label-lg',
                'label-md',
                'label-sm',
                'mono-md',
                'mono-sm',
            ],
        },
    },
});

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function toUrl(url: NonNullable<InertiaLinkProps['href']>): string {
    return typeof url === 'string' ? url : url.url;
}
