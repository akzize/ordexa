import assert from 'node:assert/strict';
import { execFile } from 'node:child_process';
import { readFile, writeFile } from 'node:fs/promises';
import { performance } from 'node:perf_hooks';
import { promisify } from 'node:util';
import { BlockNoteSchema, withPageBreak } from '@blocknote/core';
import {
    PDFExporter,
    typstDefaultSchemaMappings,
} from '@blocknote/xl-pdf-exporter';

const imageUrl = 'fixture:status-chart';
const image =
    '<svg xmlns="http://www.w3.org/2000/svg" width="240" height="96" viewBox="0 0 240 96"><rect width="240" height="96" fill="#e5ecff"/><path d="M24 68h48V48H24zM96 68h48V32H96zM168 68h48V16h-48z" fill="#3856a6"/></svg>';
const inline = (text) => [{ type: 'text', text, styles: {} }];
const heading = (text) => ({
    type: 'heading',
    props: { level: 1 },
    content: inline(text),
});
const paragraph = (text) => ({
    type: 'paragraph',
    props: {},
    content: inline(text),
});
const pageBreak = { type: 'pageBreak', props: {} };
const cover = { ...paragraph('Ordexa synthetic release report'), id: 'cover' };
const contents = { ...paragraph('Table of contents'), id: 'contents' };
const imageBlock = {
    type: 'image',
    props: {
        url: imageUrl,
        caption: 'Synthetic status chart',
        previewWidth: 240,
    },
};
const table = {
    type: 'table',
    props: {},
    content: {
        type: 'tableContent',
        headerRows: 1,
        rows: [
            { cells: [inline('Item'), inline('Outcome')] },
            ...Array.from({ length: 70 }, (_, index) => ({
                cells: [
                    inline(`Item ${String(index + 1).padStart(2, '0')}`),
                    inline('Validated successfully'),
                ],
            })),
        ],
    },
};
const blocks = [
    cover,
    paragraph('December 2026 · English and French'),
    pageBreak,
    contents,
    pageBreak,
    heading('Résumé de livraison'),
    paragraph('Équipe prête. Déploiement vérifié à Casablanca.'),
    imageBlock,
    {
        type: 'codeBlock',
        props: { language: 'javascript' },
        content: inline('const releaseReady = true;'),
    },
    heading('Validation results'),
    table,
].map((block, index) => ({ id: `fixture-${index}`, children: [], ...block }));

const wasm = await readFile(
    new URL(import.meta.resolve('@blocknote/xl-typst-compiler/wasm')),
);
const exporter = new PDFExporter(
    withPageBreak(BlockNoteSchema.create()),
    {
        ...typstDefaultSchemaMappings,
        blockMapping: {
            ...typstDefaultSchemaMappings.blockMapping,
            paragraph(block, renderer) {
                // Only these synthetic fixture blocks receive trusted Typst markup.
                if (block.id === 'cover') {
                    return '#align(center)[#text(size: 26pt, weight: "bold")[Ordexa synthetic release report]]';
                }
                if (block.id === 'contents') {
                    return '#outline(title: [Table of contents])';
                }
                return typstDefaultSchemaMappings.blockMapping.paragraph(
                    block,
                    renderer,
                );
            },
        },
    },
    {
        wasm,
        async resolveFileUrl(url) {
            assert.equal(
                url,
                imageUrl,
                'Only the local synthetic image is allowed',
            );
            return `data:image/svg+xml;base64,${Buffer.from(image).toString('base64')}`;
        },
    },
);

const startedAt = performance.now();
const result = await exporter.toPDF(blocks, {
    title: 'Ordexa synthetic release report',
    lang: 'fr',
    footer: '#align(center)[#context counter(page).display()]',
});
const elapsedMs = Math.round(performance.now() - startedAt);
assert.ok(!result.error, JSON.stringify(result.compileErrors));
assert.deepEqual(result.compileWarnings, []);

const output = process.argv[2] ?? 'ordexa-synthetic-report.pdf';
await writeFile(output, result.bytes);
const { stdout: extracted } = await promisify(execFile)('pdftotext', [
    '-layout',
    output,
    '-',
]);
const pages = extracted.split('\f').filter((page) => page.trim());
assert.ok(
    pages.length >= 4,
    'Expected cover, contents, and at least two body pages',
);
assert.match(pages[0], /Ordexa synthetic release report/);
assert.match(pages[1], /Table of contents/);
assert.match(pages[1], /Résumé de livraison/);
assert.match(pages[1], /Validation results/);
assert.match(pages[2], /Équipe prête\. Déploiement vérifié à Casablanca\./);
assert.match(pages[2], /Synthetic status chart/);
assert.match(pages[2], /const releaseReady = true;/);
const exportedItems = Array.from(
    extracted.matchAll(/Item (\d+)\s+Validated successfully/g),
    (match) => Number(match[1]),
);
assert.deepEqual(
    exportedItems,
    Array.from({ length: 70 }, (_, index) => index + 1),
);
for (const page of pages.slice(2)) {
    assert.match(page, /Item\s+Outcome/);
}
pages.forEach((page, index) =>
    assert.equal(page.trimEnd().split('\n').at(-1).trim(), String(index + 1)),
);

await assert.rejects(
    exporter.toPDF(
        [
            {
                ...imageBlock,
                id: 'blocked-image',
                children: [],
                props: { url: 'https://example.invalid/image.svg' },
            },
        ],
        {
            lang: 'fr',
        },
    ),
    /Only the local synthetic image is allowed/,
);
await assert.rejects(
    exporter.toPDF(
        [
            {
                id: 'unmapped',
                type: 'unsupportedFixture',
                props: {},
                children: [],
            },
        ],
        { lang: 'fr' },
    ),
    /missing a block mapping for block type "unsupportedFixture"/,
);
console.log(
    JSON.stringify({
        output,
        pages: pages.length,
        bytes: result.bytes.length,
        elapsedMs,
        maxRssKiB: process.resourceUsage().maxRSS,
        pdfUA: result.pdfUA,
    }),
);
