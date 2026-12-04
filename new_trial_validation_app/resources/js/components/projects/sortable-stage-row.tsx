import { useSortable } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { GripVertical } from 'lucide-react';
import type { ReactNode } from 'react';
import { TableRow } from '@/components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';

/**
 * Table row that can be reordered by dragging its grip handle. Press and hold
 * the handle (mouse or touch) and move; the keyboard works too (Space, arrows).
 * `children` receives the handle so the row can place it where it fits.
 */
export function SortableStageRow({
    id,
    disabled = false,
    children,
}: {
    readonly id: number;
    readonly disabled?: boolean;
    readonly children: (handle: ReactNode) => ReactNode;
}) {
    const { t } = useTranslation();
    const {
        attributes,
        listeners,
        setNodeRef,
        setActivatorNodeRef,
        transform,
        transition,
        isDragging,
    } = useSortable({ id, disabled });

    const handle = disabled ? null : (
        <button
            type="button"
            ref={setActivatorNodeRef}
            {...attributes}
            {...listeners}
            aria-label={t('projects.template.stage_drag')}
            title={t('projects.template.stage_drag')}
            className="flex size-8 shrink-0 cursor-grab touch-none items-center justify-center rounded-md border border-input bg-background text-muted-foreground transition hover:bg-muted hover:text-foreground active:cursor-grabbing"
        >
            <GripVertical className="size-4" />
        </button>
    );

    return (
        <TableRow
            ref={setNodeRef}
            style={{ transform: CSS.Transform.toString(transform), transition }}
            className={cn(
                isDragging && 'relative z-10 bg-background shadow-lg',
            )}
        >
            {children(handle)}
        </TableRow>
    );
}
