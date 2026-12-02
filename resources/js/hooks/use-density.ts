import { useSyncExternalStore } from 'react';
import { setCookie } from '@/lib/cookies';

export const DENSITIES = ['comfortable', 'compact'] as const;
export type Density = (typeof DENSITIES)[number];

export function isDensity(value: unknown): value is Density {
    return (DENSITIES as readonly unknown[]).includes(value);
}

const listeners = new Set<() => void>();

// The server renders <html data-density> from the cookie, so the DOM is the source of truth.
const readDensity = (): Density => {
    if (typeof document === 'undefined') {
        return 'comfortable';
    }

    const value = document.documentElement.dataset.density;

    return isDensity(value) ? value : 'comfortable';
};

const subscribe = (callback: () => void) => {
    listeners.add(callback);

    return () => listeners.delete(callback);
};

export function useDensity() {
    const density = useSyncExternalStore(
        subscribe,
        readDensity,
        () => 'comfortable' as Density,
    );

    const updateDensity = (value: Density): void => {
        document.documentElement.dataset.density = value;
        setCookie('density', value);
        listeners.forEach((listener) => listener());
    };

    return { density, updateDensity } as const;
}
