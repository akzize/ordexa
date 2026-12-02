import {
    Book,
    Briefcase,
    Code,
    FlaskConical,
    Folder,
    Globe,
    Rocket,
    Server,
    Smartphone,
    Wrench,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

export type Project = {
    id: number;
    parentId: number | null;
    name: string;
    description: string | null;
    status: string;
    progressMode: 'calculated' | 'manual';
    manualProgress: number | null;
    progress: number | null;
    startDate: string | null;
    dueDate: string | null;
    icon: string | null;
    color: string | null;
    archivedAt: string | null;
    deletedAt: string | null;
};

export type ProjectOption = { id: number; name: string };

/** Sidebar tree entry (shared `workspaceNav.projects` prop). */
export type NavProject = Pick<
    Project,
    'id' | 'parentId' | 'name' | 'icon' | 'color'
>;

/**
 * Whether `path` is `base` or one of its sub-pages, on a segment boundary so
 * `/projects/1` does not match `/projects/12`.
 */
export function isWithinPath(path: string, base: string): boolean {
    return path === base || path.startsWith(`${base}/`);
}

/** Keys match ProjectAppearance::ICONS on the server. */
export const projectIcons: Record<string, LucideIcon> = {
    folder: Folder,
    rocket: Rocket,
    code: Code,
    book: Book,
    briefcase: Briefcase,
    globe: Globe,
    server: Server,
    smartphone: Smartphone,
    wrench: Wrench,
    flask: FlaskConical,
};

/** Keys match ProjectAppearance::COLORS; full class names so Tailwind generates them. */
export const projectColors: Record<string, string> = {
    slate: 'bg-slate-500 text-white',
    red: 'bg-red-500 text-white',
    orange: 'bg-orange-500 text-white',
    amber: 'bg-amber-400 text-black',
    green: 'bg-green-600 text-white',
    teal: 'bg-teal-600 text-white',
    blue: 'bg-blue-600 text-white',
    indigo: 'bg-indigo-600 text-white',
    violet: 'bg-violet-600 text-white',
    pink: 'bg-pink-500 text-white',
};

/**
 * Orders projects depth-first (keeping the input order among siblings) and records
 * each one's depth. Projects whose parent isn't in the list are shown as roots.
 */
export function buildTree<T extends Pick<Project, 'id' | 'parentId'>>(
    projects: T[],
): { project: T; depth: number }[] {
    const ids = new Set(projects.map((project) => project.id));
    const children = new Map<number | null, T[]>();

    for (const project of projects) {
        const key =
            project.parentId !== null && ids.has(project.parentId)
                ? project.parentId
                : null;
        children.set(key, [...(children.get(key) ?? []), project]);
    }

    const rows: { project: T; depth: number }[] = [];
    const visit = (parentId: number | null, depth: number) => {
        for (const project of children.get(parentId) ?? []) {
            rows.push({ project, depth });
            visit(project.id, depth + 1);
        }
    };

    visit(null, 0);

    return rows;
}
