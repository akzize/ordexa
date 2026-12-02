import { describe, expect, it } from 'vite-plus/test';
import { toEditorBlocks } from '@/lib/editor-blocks';

describe('toEditorBlocks', () => {
    it('turns PHP empty arrays into objects for props and styles, recursively', () => {
        const stored = [
            {
                id: 'a',
                type: 'paragraph',
                props: [],
                content: [
                    { type: 'text', text: 'plain ', styles: [] },
                    { type: 'text', text: 'bold', styles: { bold: true } },
                    {
                        type: 'link',
                        href: 'https://example.test',
                        content: [{ type: 'text', text: 'link', styles: [] }],
                    },
                ],
                children: [
                    { id: 'b', type: 'divider', props: [], children: [] },
                ],
            },
        ];

        expect(toEditorBlocks(stored)).toEqual([
            {
                id: 'a',
                type: 'paragraph',
                props: {},
                content: [
                    { type: 'text', text: 'plain ', styles: {} },
                    { type: 'text', text: 'bold', styles: { bold: true } },
                    {
                        type: 'link',
                        href: 'https://example.test',
                        content: [{ type: 'text', text: 'link', styles: {} }],
                    },
                ],
                children: [
                    { id: 'b', type: 'divider', props: {}, children: [] },
                ],
            },
        ]);
    });
});
