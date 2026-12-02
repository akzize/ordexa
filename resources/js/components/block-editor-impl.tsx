import '@blocknote/shadcn/style.css';
import {
    BlockNoteSchema,
    createHeadingBlockSpec,
    defaultBlockSpecs,
} from '@blocknote/core';
import type { PartialBlock } from '@blocknote/core';
import { en, fr } from '@blocknote/core/locales';
import { useCreateBlockNote } from '@blocknote/react';
import { BlockNoteView } from '@blocknote/shadcn';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';
import { useTranslation } from '@/hooks/use-translation';
import { createAutosaver } from '@/lib/autosave';
import type { Autosaver, SaveState } from '@/lib/autosave';
import { toEditorBlocks } from '@/lib/editor-blocks';
import { backgroundRequest, firstError } from '@/lib/http';
import type { EditorDocument } from '@/components/block-editor';

/**
 * The blocks the server accepts (App\Modules\Content\BlockDocument). Tables,
 * toggles and media other than images are left out; headings stop at level 3.
 */
const schema = BlockNoteSchema.create({
    blockSpecs: {
        paragraph: defaultBlockSpecs.paragraph,
        heading: createHeadingBlockSpec({
            levels: [1, 2, 3],
            allowToggleHeadings: false,
        }),
        quote: defaultBlockSpecs.quote,
        bulletListItem: defaultBlockSpecs.bulletListItem,
        numberedListItem: defaultBlockSpecs.numberedListItem,
        checkListItem: defaultBlockSpecs.checkListItem,
        codeBlock: defaultBlockSpecs.codeBlock,
        divider: defaultBlockSpecs.divider,
        image: defaultBlockSpecs.image,
    },
});

type Blocks = PartialBlock<typeof schema.blockSchema>[];

export default function BlockEditorImpl({
    initial,
    saveUrl,
    uploadUrl,
    editable,
    label,
}: {
    initial: EditorDocument | null;
    saveUrl: string;
    uploadUrl: string | null;
    editable: boolean;
    label: string;
}) {
    const { t, locale } = useTranslation();
    const { resolvedAppearance } = useAppearance();
    const [state, setState] = useState<SaveState>('saved');
    const [message, setMessage] = useState('');
    const saver = useRef<Autosaver<unknown[]> | null>(null);
    // Read by the beforeunload handler, which outlives a single render.
    const stateRef = useRef<SaveState>('saved');
    useEffect(() => {
        stateRef.current = state;
    }, [state]);
    // Set while the editor shows the server's version, so that isn't saved back.
    const replacing = useRef(false);

    const editor = useCreateBlockNote(
        {
            schema,
            dictionary: locale === 'fr' ? fr : en,
            initialContent:
                initial && initial.blocks.length > 0
                    ? (toEditorBlocks(initial.blocks) as Blocks)
                    : undefined,
            uploadFile: uploadUrl
                ? async (file: File) => {
                      const body = new FormData();
                      body.append('file', file);
                      const response = await backgroundRequest(uploadUrl, {
                          method: 'POST',
                          body,
                      });

                      if (!response.ok) {
                          const error =
                              (await firstError(response)) ||
                              t('editor.upload_failed');
                          toast.error(error);
                          throw new Error(error);
                      }

                      return ((await response.json()) as { url: string }).url;
                  }
                : undefined,
        },
        [locale],
    );

    useEffect(() => {
        if (!editable) {
            return;
        }

        const autosaver = createAutosaver<unknown[]>({
            revision: initial?.revision ?? 0,
            onState: (next, detail) => {
                setState(next);
                setMessage(detail?.message ?? '');
            },
            save: async (blocks, revision) => {
                const response = await backgroundRequest(saveUrl, {
                    method: 'PUT',
                    body: JSON.stringify({ blocks, revision }),
                    json: true,
                });

                if (response.ok) {
                    const body = (await response.json()) as {
                        revision: number;
                    };

                    return { status: 'saved', revision: body.revision };
                }

                if (response.status === 409) {
                    const body = (await response.json()) as {
                        revision: number;
                        blocks: unknown[];
                    };

                    return {
                        status: 'conflict',
                        revision: body.revision,
                        document: body.blocks,
                    };
                }

                return { status: 'error', message: await firstError(response) };
            },
        });
        saver.current = autosaver;

        // Unsaved work: ask before the tab closes; save when the page is left in-app.
        const warn = (event: BeforeUnloadEvent) => {
            if (stateRef.current !== 'saved') {
                event.preventDefault();
            }
        };
        window.addEventListener('beforeunload', warn);

        return () => {
            window.removeEventListener('beforeunload', warn);
            void autosaver.flush();
            autosaver.dispose();
            saver.current = null;
        };
        // The document's identity (its save URL) decides the autosaver's lifetime.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [saveUrl, editable]);

    const takeTheirs = () => {
        const theirs = saver.current?.takeTheirs();

        if (theirs) {
            replacing.current = true;
            editor.replaceBlocks(
                editor.document,
                toEditorBlocks(theirs) as Blocks,
            );
            replacing.current = false;
        }
    };

    return (
        <div className="space-y-2">
            <div className="rounded-lg border bg-card py-2">
                <BlockNoteView
                    editor={editor}
                    editable={editable}
                    theme={resolvedAppearance}
                    aria-label={label}
                    onChange={() => {
                        if (!replacing.current) {
                            saver.current?.change(editor.document);
                        }
                    }}
                />
            </div>

            {editable && (
                <SaveStatus
                    state={state}
                    message={message}
                    onRetry={() => void saver.current?.flush()}
                    onKeepMine={() => void saver.current?.keepMine()}
                    onTakeTheirs={takeTheirs}
                />
            )}
        </div>
    );
}

function SaveStatus({
    state,
    message,
    onRetry,
    onKeepMine,
    onTakeTheirs,
}: {
    state: SaveState;
    message: string;
    onRetry: () => void;
    onKeepMine: () => void;
    onTakeTheirs: () => void;
}) {
    const { t } = useTranslation();

    if (state === 'conflict') {
        return (
            <div
                role="alert"
                className="flex flex-wrap items-center gap-3 rounded-lg border border-amber/60 bg-amber-container px-3 py-2 text-sm text-on-amber-container"
            >
                <span className="flex-1">{t('editor.conflict')}</span>
                <Button size="sm" variant="outline" onClick={onTakeTheirs}>
                    {t('editor.take_theirs')}
                </Button>
                <Button size="sm" onClick={onKeepMine}>
                    {t('editor.keep_mine')}
                </Button>
            </div>
        );
    }

    if (state === 'error') {
        return (
            <div
                role="alert"
                className="flex flex-wrap items-center gap-3 rounded-lg bg-coral-container px-3 py-2 text-sm text-on-coral-container"
            >
                <span className="flex-1">{message || t('editor.error')}</span>
                <Button size="sm" variant="outline" onClick={onRetry}>
                    {t('editor.retry')}
                </Button>
            </div>
        );
    }

    return (
        <p
            role="status"
            aria-live="polite"
            className="text-xs text-muted-foreground"
        >
            {t(`editor.state.${state}`)}
        </p>
    );
}
