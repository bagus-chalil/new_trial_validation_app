import { Form } from '@inertiajs/react';
import { Palette } from 'lucide-react';
import { useState } from 'react';
import ProjectController from '@/actions/App/Http/Controllers/ProjectController';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTranslation } from '@/hooks/use-translation';

export type CategoryColors = Record<string, string>;

/** Neutral colour for a project without a (known) category. */
export const NO_CATEGORY_COLOR = '#94a3b8';

export function categoryColor(
    colors: CategoryColors,
    category: string | null | undefined,
): string {
    return (category && colors[category]) || NO_CATEGORY_COLOR;
}

/** Category name with its colour dot. The text carries the meaning. */
export function CategoryBadge({
    category,
    colors,
}: {
    readonly category: string | null | undefined;
    readonly colors: CategoryColors;
}) {
    if (!category) {
        return <span className="text-muted-foreground">-</span>;
    }

    return (
        <span className="inline-flex items-center gap-1.5">
            <span
                aria-hidden
                className="size-2.5 shrink-0 rounded-full"
                style={{ backgroundColor: categoryColor(colors, category) }}
            />
            {category}
        </span>
    );
}

/** Admin dialog: one colour picker per category, saved together. */
export function CategoryColorsButton({
    colors,
}: {
    readonly colors: CategoryColors;
}) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const [draft, setDraft] = useState<CategoryColors>(colors);
    const names = Object.keys(colors);

    return (
        <>
            <Button
                variant="outline"
                size="sm"
                onClick={() => {
                    setDraft(colors);
                    setOpen(true);
                }}
            >
                <Palette />
                {t('projects.category_colors.button')}
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            {t('projects.category_colors.title')}
                        </DialogTitle>
                        <DialogDescription>
                            {t('projects.category_colors.description')}
                        </DialogDescription>
                    </DialogHeader>
                    <Form
                        {...ProjectController.saveCategoryColors.form()}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setOpen(false)}
                        className="space-y-4"
                    >
                        {({ processing }) => (
                            <>
                                <ul className="space-y-2">
                                    {names.map((name) => (
                                        <li
                                            key={name}
                                            className="flex items-center justify-between gap-3 rounded-md border px-3 py-2"
                                        >
                                            <CategoryBadge
                                                category={name}
                                                colors={draft}
                                            />
                                            <input
                                                type="color"
                                                name={`colors[${name}]`}
                                                value={draft[name]}
                                                aria-label={name}
                                                onChange={(e) =>
                                                    setDraft({
                                                        ...draft,
                                                        [name]: e.target.value,
                                                    })
                                                }
                                                className="h-8 w-12 cursor-pointer rounded border bg-background p-0.5"
                                            />
                                        </li>
                                    ))}
                                </ul>
                                <DialogFooter>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setOpen(false)}
                                    >
                                        {t('projects.category_colors.cancel')}
                                    </Button>
                                    <Button type="submit" disabled={processing}>
                                        {t('projects.category_colors.save')}
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </>
    );
}
