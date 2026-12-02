import { useSyncExternalStore } from 'react';

const listeners = new Set<() => void>();
let now = new Date();
let timer: ReturnType<typeof setInterval> | undefined;

const tick = () => {
    now = new Date();
    listeners.forEach((listener) => listener());
};

const subscribe = (callback: () => void) => {
    listeners.add(callback);

    if (timer === undefined) {
        now = new Date();
        timer = setInterval(tick, 60_000);
    }

    return () => {
        listeners.delete(callback);

        if (listeners.size === 0) {
            clearInterval(timer);
            timer = undefined;
        }
    };
};

/**
 * The browser's current time, refreshed every minute. It is `null` during SSR and
 * hydration, so text that depends on the clock or the user's timezone (greetings,
 * "5 minutes ago", "Today") renders only on the client and never mismatches.
 */
export function useNow(): Date | null {
    return useSyncExternalStore(
        subscribe,
        () => now,
        () => null,
    );
}
