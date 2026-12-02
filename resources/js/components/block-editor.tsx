import { lazy, Suspense } from 'react';
import { useHydrated } from '@/hooks/use-hydrated';
import { useTranslation } from '@/hooks/use-translation';

/** A saved editor document as the server sends it (Content::editorState). */
export type EditorDocument = { blocks: unknown[]; revision: number };

// BlockNote needs the DOM and is large: load it in the browser only, on demand.
const BlockEditorImpl = lazy(() => import('@/components/block-editor-impl'));

/**
 * Rich-text block editor with autosave. Renders a placeholder during SSR and while
 * the editor bundle loads, so server and client markup always match.
 */
export function BlockEditor(props: {
    initial: EditorDocument | null;
    saveUrl: string;
    uploadUrl: string | null;
    editable: boolean;
    label: string;
}) {
    const hydrated = useHydrated();
    const placeholder = <EditorPlaceholder />;

    return hydrated ? (
        <Suspense fallback={placeholder}>
            <BlockEditorImpl {...props} />
        </Suspense>
    ) : (
        placeholder
    );
}

function EditorPlaceholder() {
    const { t } = useTranslation();

    return (
        <div
            aria-busy="true"
            className="flex min-h-24 items-center rounded-lg border bg-card px-4 text-sm text-muted-foreground"
        >
            {t('editor.loading')}
        </div>
    );
}
