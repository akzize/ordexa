export type SaveState = 'saved' | 'dirty' | 'saving' | 'conflict' | 'error';

export type Conflict<T> = { revision: number; document: T };

export type SaveResult<T> =
    | { status: 'saved'; revision: number }
    | { status: 'conflict'; revision: number; document: T }
    | { status: 'error'; message: string };

export type Autosaver<T> = {
    /** Records the latest document and saves it once edits pause. */
    change: (document: T) => void;
    /** Saves any pending change now (for example before leaving the page). */
    flush: () => Promise<void>;
    /** Saves the local document over the server's newer one. */
    keepMine: () => Promise<void>;
    /** Accepts the server's document; returns it so the editor can show it. */
    takeTheirs: () => T | null;
    revision: () => number;
    dispose: () => void;
};

/**
 * Debounced autosave with optimistic concurrency. Every save names the revision it
 * started from; the server answers with a new revision or a conflict. On conflict
 * nothing is overwritten until the user chooses (keep mine or take theirs), and
 * edits made meanwhile are kept locally. Only one save is in flight at a time.
 */
export function createAutosaver<T>({
    revision: initialRevision,
    save,
    onState,
    delay = 1000,
}: {
    revision: number;
    save: (document: T, revision: number) => Promise<SaveResult<T>>;
    onState: (
        state: SaveState,
        detail?: { conflict?: Conflict<T>; message?: string },
    ) => void;
    delay?: number;
}): Autosaver<T> {
    let revision = initialRevision;
    let pending: T | null = null;
    let conflict: Conflict<T> | null = null;
    let timer: ReturnType<typeof setTimeout> | null = null;
    let inFlight: Promise<void> | null = null;
    let disposed = false;

    const schedule = (wait: number) => {
        if (timer !== null) {
            clearTimeout(timer);
        }

        timer = setTimeout(() => {
            timer = null;
            void flush();
        }, wait);
    };

    const run = async (): Promise<void> => {
        if (pending === null || conflict !== null) {
            return;
        }

        const document = pending;
        pending = null;
        onState('saving');

        let result: SaveResult<T>;

        try {
            result = await save(document, revision);
        } catch {
            result = { status: 'error', message: '' };
        }

        if (result.status === 'saved') {
            revision = result.revision;

            if (pending !== null) {
                // Edited while saving: save the newer document next.
                onState('dirty');
                schedule(0);
            } else {
                onState('saved');
            }

            return;
        }

        // Keep the unsaved document (newer local edits win over the one just sent).
        pending ??= document;

        if (result.status === 'conflict') {
            conflict = { revision: result.revision, document: result.document };
            onState('conflict', { conflict });
        } else {
            onState('error', { message: result.message });
        }
    };

    const flush = async (): Promise<void> => {
        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
        }

        while (inFlight !== null) {
            await inFlight;
        }

        if (disposed && pending === null) {
            return;
        }

        inFlight = run().finally(() => {
            inFlight = null;
        });

        await inFlight;
    };

    return {
        change(document) {
            pending = document;

            if (conflict !== null) {
                return;
            }

            onState('dirty');
            schedule(delay);
        },
        flush,
        async keepMine() {
            if (conflict === null) {
                return;
            }

            revision = conflict.revision;
            conflict = null;
            await flush();
        },
        takeTheirs() {
            if (conflict === null) {
                return null;
            }

            const theirs = conflict.document;
            revision = conflict.revision;
            conflict = null;
            pending = null;
            onState('saved');

            return theirs;
        },
        revision: () => revision,
        dispose() {
            disposed = true;

            if (timer !== null) {
                clearTimeout(timer);
                timer = null;
            }
        },
    };
}
