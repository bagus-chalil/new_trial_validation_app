import { Link } from '@inertiajs/react';
import { TableCell, TableRow } from '@/components/ui/table';
import { show } from '@/routes/projects';

type WithProject = {
    project_id: number;
    project_name: string;
    project_code: string;
};

export type ProjectGroup<T extends WithProject> = {
    projectId: number;
    name: string;
    code: string;
    rows: T[];
};

/** Groups rows that are already ordered by project into one block per project. */
export function groupByProject<T extends WithProject>(
    rows: T[],
): ProjectGroup<T>[] {
    const groups: ProjectGroup<T>[] = [];

    for (const row of rows) {
        const last = groups[groups.length - 1];

        if (last && last.projectId === row.project_id) {
            last.rows.push(row);
        } else {
            groups.push({
                projectId: row.project_id,
                name: row.project_name,
                code: row.project_code,
                rows: [row],
            });
        }
    }

    return groups;
}

/** Full-width header row that introduces one project's quotations / POs. */
export function ProjectGroupHeader({
    group,
    colSpan,
    itemLabel,
}: {
    readonly group: ProjectGroup<WithProject>;
    readonly colSpan: number;
    readonly itemLabel: string;
}) {
    return (
        <TableRow className="bg-muted/40 hover:bg-muted/40">
            <TableCell colSpan={colSpan} className="py-2">
                <div className="flex flex-wrap items-baseline justify-between gap-2">
                    <Link
                        href={show(group.projectId).url}
                        className="font-semibold underline-offset-2 hover:underline"
                    >
                        {group.name}
                        {group.code && (
                            <span className="ml-2 text-xs font-normal text-muted-foreground">
                                {group.code}
                            </span>
                        )}
                    </Link>
                    <span className="text-xs text-muted-foreground">
                        {group.rows.length} {itemLabel}
                    </span>
                </div>
            </TableCell>
        </TableRow>
    );
}
