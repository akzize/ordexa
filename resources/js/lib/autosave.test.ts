import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { createAutosaver } from '@/lib/autosave';
import type { SaveResult, SaveState } from '@/lib/autosave';

type Doc = string;

function setup(responses: SaveResult<Doc>[]) {
    const calls: { document: Doc; revision: number }[] = [];
    const states: SaveState[] = [];
    const save = vi.fn(async (document: Doc, revision: number) => {
        calls.push({ document, revision });

        return (
            responses.shift() ?? {
                status: 'saved' as const,
                revision: revision + 1,
            }
        );
    });
    const saver = createAutosaver<Doc>({
        revision: 3,
        save,
        delay: 1000,
        onState: (state) => states.push(state),
    });

    return { saver, save, calls, states };
}

describe('createAutosaver', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('saves once after edits pause, with the base revision', async () => {
        const { saver, calls, states } = setup([]);

        saver.change('a');
        saver.change('ab');
        await vi.advanceTimersByTimeAsync(999);
        expect(calls).toEqual([]);

        await vi.advanceTimersByTimeAsync(1);
        expect(calls).toEqual([{ document: 'ab', revision: 3 }]);
        expect(saver.revision()).toBe(4);
        expect(states.at(-1)).toBe('saved');
    });

    it('saves edits made during a save afterwards, on the new revision', async () => {
        let release: (result: SaveResult<Doc>) => void = () => {};
        const calls: { document: Doc; revision: number }[] = [];
        const saver = createAutosaver<Doc>({
            revision: 1,
            onState: () => {},
            save: (document, revision) => {
                calls.push({ document, revision });

                return calls.length === 1
                    ? new Promise((resolve) => (release = resolve))
                    : Promise.resolve({
                          status: 'saved',
                          revision: revision + 1,
                      });
            },
        });

        saver.change('first');
        await vi.advanceTimersByTimeAsync(1000);
        saver.change('second');
        release({ status: 'saved', revision: 2 });
        await vi.advanceTimersByTimeAsync(1000);

        expect(calls).toEqual([
            { document: 'first', revision: 1 },
            { document: 'second', revision: 2 },
        ]);
        expect(saver.revision()).toBe(3);
    });

    it('surfaces a conflict and saves nothing more until the user chooses', async () => {
        const { saver, calls, states } = setup([
            { status: 'conflict', revision: 7, document: 'theirs' },
        ]);

        saver.change('mine');
        await vi.advanceTimersByTimeAsync(1000);
        expect(states.at(-1)).toBe('conflict');

        saver.change('mine, edited again');
        await vi.advanceTimersByTimeAsync(5000);
        expect(calls).toHaveLength(1);

        await saver.keepMine();
        expect(calls.at(-1)).toEqual({
            document: 'mine, edited again',
            revision: 7,
        });
        expect(saver.revision()).toBe(8);
    });

    it('can take the server version instead', async () => {
        const { saver, calls } = setup([
            { status: 'conflict', revision: 7, document: 'theirs' },
        ]);

        saver.change('mine');
        await vi.advanceTimersByTimeAsync(1000);

        expect(saver.takeTheirs()).toBe('theirs');
        expect(saver.revision()).toBe(7);

        await saver.flush();
        expect(calls).toHaveLength(1);
    });

    it('keeps the document after an error and retries on flush', async () => {
        const { saver, calls, states } = setup([
            { status: 'error', message: 'offline' },
        ]);

        saver.change('draft');
        await vi.advanceTimersByTimeAsync(1000);
        expect(states.at(-1)).toBe('error');

        await saver.flush();
        expect(calls.map((call) => call.document)).toEqual(['draft', 'draft']);
        expect(states.at(-1)).toBe('saved');
    });

    it('treats a thrown save as an error, not a lost edit', async () => {
        const states: SaveState[] = [];
        let attempts = 0;
        const saver = createAutosaver<Doc>({
            revision: 0,
            onState: (state) => states.push(state),
            save: async (_document, revision) => {
                attempts += 1;

                if (attempts === 1) {
                    throw new Error('network');
                }

                return { status: 'saved', revision: revision + 1 };
            },
        });

        saver.change('x');
        await vi.advanceTimersByTimeAsync(1000);
        expect(states.at(-1)).toBe('error');

        await saver.flush();
        expect(saver.revision()).toBe(1);
    });
});
