import { describe, expect, it } from 'vite-plus/test';
import { buildTree } from '@/lib/projects';
import type { Project } from '@/lib/projects';

const project = (
    id: number,
    parentId: number | null,
    name: string,
): Project => ({
    id,
    parentId,
    name,
    description: null,
    status: 'active',
    progressMode: 'calculated',
    manualProgress: null,
    progress: null,
    startDate: null,
    dueDate: null,
    icon: null,
    color: null,
    archivedAt: null,
    deletedAt: null,
});

describe('buildTree', () => {
    it('orders projects depth-first with their depth', () => {
        const rows = buildTree([
            project(1, null, 'Alpha'),
            project(2, null, 'Beta'),
            project(3, 1, 'Alpha child'),
            project(4, 3, 'Alpha grandchild'),
        ]);

        expect(rows.map((row) => [row.project.name, row.depth])).toEqual([
            ['Alpha', 0],
            ['Alpha child', 1],
            ['Alpha grandchild', 2],
            ['Beta', 0],
        ]);
    });

    it('shows projects whose parent is not listed as roots', () => {
        const rows = buildTree([project(5, 99, 'Orphan')]);

        expect(rows).toEqual([{ project: rows[0].project, depth: 0 }]);
    });
});
