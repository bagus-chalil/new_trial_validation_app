import { Form, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, X } from 'lucide-react';
import type { ReactNode } from 'react';
import { useMemo, useState } from 'react';
import ProjectStageTemplateController from '@/actions/App/Http/Controllers/ProjectStageTemplateController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';

export type TemplateStageDef = {
    name: string;
    pic: string;
    days: number;
    par: boolean;
};

export type StageTemplate = {
    id: number | null;
    name: string;
    category: string;
    owner_name: string;
    stages: TemplateStageDef[];
};

type DialogBase = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
};

function Field({
    label,
    error,
    className,
    children,
}: {
    readonly label: string;
    readonly error?: string;
    readonly className?: string;
    readonly children: ReactNode;
}) {
    return (
        <div className={cn('grid min-w-0 gap-2', className)}>
            <Label>{label}</Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

const todayIso = () => new Date().toISOString().slice(0, 10);

const totalDays = (stages: TemplateStageDef[]) =>
    stages.reduce((sum, s) => sum + (Number(s.days) || 0), 0);

/** Where the template would end if its first stage started on $start (mirrors StageScheduler::build). */
function previewEnd(stages: TemplateStageDef[], start: string): string | null {
    if (!start || stages.length === 0) {
        return null;
    }

    const day = 86_400_000;
    let cursor = Date.parse(`${start}T00:00:00Z`);
    let prevStart = cursor;
    let last = cursor;

    stages.forEach((s, i) => {
        const from = s.par && i > 0 ? prevStart : cursor;
        const to = from + (Math.max(1, s.days) - 1) * day;
        prevStart = from;
        cursor = Math.max(cursor, to + day);
        last = Math.max(last, to);
    });

    return new Date(last).toISOString().slice(0, 10);
}

/** "Muat Template" (replace) and "Sisipkan dari Template" (insert). */
export function ApplyTemplateDialog({
    open,
    onOpenChange,
    projectId,
    templates,
    mode,
    suggestedStart,
    existingStages,
}: DialogBase & {
    readonly projectId: number;
    readonly templates: StageTemplate[];
    readonly mode: 'replace' | 'insert';
    readonly suggestedStart: string | null;
    readonly existingStages: number;
}) {
    const { t, formatDateOnly } = useTranslation();
    const [templateId, setTemplateId] = useState<number | null>(null);
    const [start, setStart] = useState(
        mode === 'insert' && suggestedStart ? suggestedStart : todayIso(),
    );
    const prefix = mode === 'replace' ? 'load' : 'insert';
    const chosen = templates.find((tpl) => tpl.id === templateId) ?? null;
    const end = chosen ? previewEnd(chosen.stages, start) : null;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>
                        {t(`projects.template.${prefix}_title`)}
                    </DialogTitle>
                    <DialogDescription>
                        {t(`projects.template.${prefix}_description`)}
                    </DialogDescription>
                </DialogHeader>
                {templates.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('projects.template.none')}
                    </p>
                ) : (
                    <Form
                        {...ProjectStageTemplateController.apply.form(
                            projectId,
                        )}
                        options={{ preserveScroll: true }}
                        onSuccess={() => onOpenChange(false)}
                        className="grid gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <input type="hidden" name="mode" value={mode} />
                                <input
                                    type="hidden"
                                    name="template_id"
                                    value={templateId ?? ''}
                                />

                                {mode === 'replace' && existingStages > 0 && (
                                    <div className="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
                                        {t(
                                            'projects.template.replace_warning',
                                            {
                                                count: existingStages,
                                            },
                                        )}
                                    </div>
                                )}

                                <div className="grid gap-4 md:grid-cols-2">
                                    <div className="space-y-2">
                                        <Label>
                                            {t('projects.template.template')}
                                        </Label>
                                        <div
                                            role="radiogroup"
                                            className="max-h-72 space-y-2 overflow-y-auto pr-1"
                                        >
                                            {templates.map((tpl) => {
                                                const selected =
                                                    tpl.id === templateId;

                                                return (
                                                    <button
                                                        key={tpl.id}
                                                        type="button"
                                                        role="radio"
                                                        aria-checked={selected}
                                                        onClick={() =>
                                                            setTemplateId(
                                                                tpl.id,
                                                            )
                                                        }
                                                        className={cn(
                                                            'w-full rounded-lg border p-3 text-left transition',
                                                            selected
                                                                ? 'border-brand bg-brand/5 ring-2 ring-brand/30'
                                                                : 'hover:border-foreground/30 hover:bg-muted/50',
                                                        )}
                                                    >
                                                        <div className="font-medium">
                                                            {tpl.name}
                                                        </div>
                                                        <div className="mt-1 flex flex-wrap gap-1.5 text-xs text-muted-foreground">
                                                            <span className="rounded-full bg-muted px-2 py-0.5">
                                                                {t(
                                                                    'projects.template.stage_count',
                                                                    {
                                                                        count: tpl
                                                                            .stages
                                                                            .length,
                                                                    },
                                                                )}
                                                            </span>
                                                            <span className="rounded-full bg-muted px-2 py-0.5">
                                                                {t(
                                                                    'projects.template.total_days',
                                                                    {
                                                                        days: totalDays(
                                                                            tpl.stages,
                                                                        ),
                                                                    },
                                                                )}
                                                            </span>
                                                            {tpl.owner_name && (
                                                                <span className="rounded-full bg-muted px-2 py-0.5">
                                                                    PIC:{' '}
                                                                    {
                                                                        tpl.owner_name
                                                                    }
                                                                </span>
                                                            )}
                                                            {tpl.category && (
                                                                <span className="rounded-full bg-muted px-2 py-0.5">
                                                                    {
                                                                        tpl.category
                                                                    }
                                                                </span>
                                                            )}
                                                        </div>
                                                    </button>
                                                );
                                            })}
                                        </div>
                                        <InputError
                                            message={errors.template_id}
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label>
                                            {t('projects.template.preview')}
                                        </Label>
                                        {chosen ? (
                                            <ol className="max-h-72 space-y-1.5 overflow-y-auto rounded-lg border bg-muted/30 p-3">
                                                {chosen.stages.map((s, i) => (
                                                    <li
                                                        key={i}
                                                        className="flex items-center gap-2 text-sm"
                                                    >
                                                        <span className="flex size-5 shrink-0 items-center justify-center rounded-full border text-[11px] text-muted-foreground">
                                                            {i + 1}
                                                        </span>
                                                        <span className="min-w-0 flex-1 truncate">
                                                            {s.name}
                                                        </span>
                                                        {s.par && (
                                                            <span className="rounded bg-sky-100 px-1.5 text-[10px] text-sky-800 dark:bg-sky-950 dark:text-sky-200">
                                                                {t(
                                                                    'projects.template.parallel',
                                                                )}
                                                            </span>
                                                        )}
                                                        <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                                            {t(
                                                                'projects.template.total_days',
                                                                {
                                                                    days: s.days,
                                                                },
                                                            )}
                                                        </span>
                                                    </li>
                                                ))}
                                            </ol>
                                        ) : (
                                            <p className="rounded-lg border border-dashed p-4 text-sm text-muted-foreground">
                                                {t(
                                                    'projects.template.pick_hint',
                                                )}
                                            </p>
                                        )}
                                    </div>
                                </div>

                                <Field
                                    label={t('projects.template.start_date')}
                                    error={errors.start_date}
                                >
                                    <div className="flex flex-wrap items-center gap-3">
                                        <Input
                                            type="date"
                                            name="start_date"
                                            required
                                            value={start}
                                            onChange={(e) =>
                                                setStart(e.target.value)
                                            }
                                            className="w-48"
                                        />
                                        {end && (
                                            <span className="text-sm text-muted-foreground">
                                                {t(
                                                    'projects.template.ends_on',
                                                    {
                                                        date: formatDateOnly(
                                                            end,
                                                        ),
                                                    },
                                                )}
                                            </span>
                                        )}
                                    </div>
                                </Field>

                                <DialogFooter>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => onOpenChange(false)}
                                    >
                                        {t('projects.template.cancel')}
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={processing || !chosen}
                                    >
                                        {t('projects.template.apply')}
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                )}
            </DialogContent>
        </Dialog>
    );
}

/** "Susun Ulang Jadwal". */
export function RescheduleDialog({
    open,
    onOpenChange,
    projectId,
    currentStart,
}: DialogBase & {
    readonly projectId: number;
    readonly currentStart: string | null;
}) {
    const { t } = useTranslation();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {t('projects.template.reschedule_title')}
                    </DialogTitle>
                    <DialogDescription>
                        {t('projects.template.reschedule_description')}
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...ProjectStageTemplateController.reschedule.form(
                        projectId,
                    )}
                    options={{ preserveScroll: true }}
                    onSuccess={() => onOpenChange(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <Field
                                label={t('projects.template.start_date')}
                                error={errors.start_date}
                            >
                                <Input
                                    type="date"
                                    name="start_date"
                                    required
                                    defaultValue={currentStart ?? todayIso()}
                                />
                            </Field>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => onOpenChange(false)}
                                >
                                    {t('projects.template.cancel')}
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    {t('projects.template.apply')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

/** "Simpan Jadi Template". */
export function SaveAsTemplateDialog({
    open,
    onOpenChange,
    projectId,
    defaultName,
    hasStages,
}: DialogBase & {
    readonly projectId: number;
    readonly defaultName: string;
    readonly hasStages: boolean;
}) {
    const { t } = useTranslation();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {t('projects.template.save_title')}
                    </DialogTitle>
                    <DialogDescription>
                        {t('projects.template.save_description')}
                    </DialogDescription>
                </DialogHeader>
                {hasStages ? (
                    <Form
                        {...ProjectStageTemplateController.saveFromProject.form(
                            projectId,
                        )}
                        options={{ preserveScroll: true }}
                        onSuccess={() => onOpenChange(false)}
                        className="grid gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <Field
                                    label={t('projects.template.name')}
                                    error={errors.name}
                                >
                                    <Input
                                        name="name"
                                        required
                                        maxLength={160}
                                        defaultValue={defaultName}
                                    />
                                </Field>
                                <DialogFooter>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => onOpenChange(false)}
                                    >
                                        {t('projects.template.cancel')}
                                    </Button>
                                    <Button type="submit" disabled={processing}>
                                        {t('projects.template.save_as')}
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        {t('projects.template.empty_stages')}
                    </p>
                )}
            </DialogContent>
        </Dialog>
    );
}

/**
 * "Kelola Template": every template is edited in one dialog and saved as a
 * whole list (a template that is removed here is deleted on save).
 */
export function ManageTemplatesDialog({
    open,
    onOpenChange,
    templates,
}: DialogBase & { readonly templates: StageTemplate[] }) {
    const { t } = useTranslation();
    const form = useForm<{ templates: StageTemplate[] }>({
        templates: templates.map((tpl) => ({
            ...tpl,
            stages: tpl.stages.map((s) => ({ ...s })),
        })),
    });
    const [selected, setSelected] = useState(0);

    const list = form.data.templates;
    const current = list[Math.min(selected, Math.max(list.length - 1, 0))];
    const index = list.indexOf(current);
    const errors = form.errors as Record<string, string | undefined>;

    const estimate = useMemo(
        () => (current ? totalDays(current.stages) : 0),
        [current],
    );

    function patchTemplate(patch: Partial<StageTemplate>) {
        form.setData(
            'templates',
            list.map((tpl, i) => (i === index ? { ...tpl, ...patch } : tpl)),
        );
    }

    function patchStage(stageIndex: number, patch: Partial<TemplateStageDef>) {
        patchTemplate({
            stages: current.stages.map((s, i) =>
                i === stageIndex ? { ...s, ...patch } : s,
            ),
        });
    }

    function moveStage(stageIndex: number, delta: -1 | 1) {
        const target = stageIndex + delta;

        if (target < 0 || target >= current.stages.length) {
            return;
        }

        const next = [...current.stages];
        [next[stageIndex], next[target]] = [next[target], next[stageIndex]];
        patchTemplate({ stages: next });
    }

    function addTemplate() {
        form.setData('templates', [
            ...list,
            {
                id: null,
                name: '',
                category: '',
                owner_name: '',
                stages: [{ name: '', pic: '', days: 1, par: false }],
            },
        ]);
        setSelected(list.length);
    }

    function removeTemplate() {
        form.setData(
            'templates',
            list.filter((_, i) => i !== index),
        );
        setSelected(0);
    }

    function save() {
        form.put(ProjectStageTemplateController.saveAll.url(), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-5xl">
                <DialogHeader>
                    <DialogTitle>
                        {t('projects.template.manage_title')}
                    </DialogTitle>
                    <DialogDescription>
                        {t('projects.template.manage_description')}
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-4 md:grid-cols-[14rem_1fr]">
                    <div className="space-y-2">
                        {list.map((tpl, i) => (
                            <button
                                key={tpl.id ?? `new-${i}`}
                                type="button"
                                onClick={() => setSelected(i)}
                                className={cn(
                                    'w-full rounded-md border p-2 text-left text-sm',
                                    i === index
                                        ? 'border-brand bg-brand/5'
                                        : 'hover:bg-muted',
                                )}
                            >
                                <div className="font-medium">
                                    {tpl.name || '—'}{' '}
                                    <span className="text-muted-foreground">
                                        ({tpl.stages.length})
                                    </span>
                                </div>
                                <div className="text-xs text-muted-foreground">
                                    {tpl.owner_name
                                        ? `PIC: ${tpl.owner_name}`
                                        : ''}
                                    {tpl.owner_name && tpl.category
                                        ? ' · '
                                        : ''}
                                    {tpl.category}
                                </div>
                            </button>
                        ))}
                        {list.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                {t('projects.template.none')}
                            </p>
                        )}
                        <Button
                            type="button"
                            size="sm"
                            className="w-full"
                            onClick={addTemplate}
                        >
                            <Plus />
                            {t('projects.template.add_template')}
                        </Button>
                    </div>

                    {current && (
                        <div className="min-w-0 space-y-4">
                            <div className="grid gap-3 md:grid-cols-3">
                                <Field
                                    label={t('projects.template.name')}
                                    error={errors[`templates.${index}.name`]}
                                >
                                    <Input
                                        value={current.name}
                                        maxLength={160}
                                        onChange={(e) =>
                                            patchTemplate({
                                                name: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field label={t('projects.template.owner')}>
                                    <Input
                                        value={current.owner_name}
                                        maxLength={100}
                                        onChange={(e) =>
                                            patchTemplate({
                                                owner_name: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field label={t('projects.template.category')}>
                                    <Input
                                        value={current.category}
                                        maxLength={100}
                                        onChange={(e) =>
                                            patchTemplate({
                                                category: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {t('projects.template.owner_hint')}
                            </p>

                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="text-sm font-medium">
                                    {t('projects.template.task_list')} (
                                    {current.stages.length}) ·{' '}
                                    <span className="font-normal text-muted-foreground">
                                        {t('projects.template.estimate', {
                                            days: estimate,
                                        })}
                                    </span>
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={() =>
                                        patchTemplate({
                                            stages: [
                                                ...current.stages,
                                                {
                                                    name: '',
                                                    pic: '',
                                                    days: 1,
                                                    par: false,
                                                },
                                            ],
                                        })
                                    }
                                >
                                    <Plus />
                                    {t('projects.template.add_task')}
                                </Button>
                            </div>

                            <div className="space-y-2">
                                {current.stages.map((s, i) => (
                                    <div
                                        key={i}
                                        className="grid items-end gap-2 rounded-md border p-2 md:grid-cols-[2rem_1fr_10rem_5rem_auto_auto]"
                                    >
                                        <div className="pb-2 text-sm text-muted-foreground">
                                            {i + 1}
                                        </div>
                                        <Field
                                            label={t(
                                                'projects.template.task_name',
                                            )}
                                            error={
                                                errors[
                                                    `templates.${index}.stages.${i}.name`
                                                ]
                                            }
                                        >
                                            <Input
                                                value={s.name}
                                                maxLength={160}
                                                onChange={(e) =>
                                                    patchStage(i, {
                                                        name: e.target.value,
                                                    })
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label={t(
                                                'projects.template.default_pic',
                                            )}
                                        >
                                            <Input
                                                value={s.pic}
                                                maxLength={100}
                                                onChange={(e) =>
                                                    patchStage(i, {
                                                        pic: e.target.value,
                                                    })
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label={t('projects.template.days')}
                                            error={
                                                errors[
                                                    `templates.${index}.stages.${i}.days`
                                                ]
                                            }
                                        >
                                            <Input
                                                type="number"
                                                min={1}
                                                max={3650}
                                                value={s.days}
                                                onChange={(e) =>
                                                    patchStage(i, {
                                                        days: Number(
                                                            e.target.value,
                                                        ),
                                                    })
                                                }
                                            />
                                        </Field>
                                        <label className="flex items-center gap-1 pb-2 text-xs text-muted-foreground">
                                            <input
                                                type="checkbox"
                                                checked={s.par}
                                                onChange={(e) =>
                                                    patchStage(i, {
                                                        par: e.target.checked,
                                                    })
                                                }
                                            />
                                            {t('projects.template.parallel')}{' '}
                                            {t(
                                                'projects.template.parallel_hint',
                                            )}
                                        </label>
                                        <div className="flex gap-1 pb-1">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="icon"
                                                aria-label={t(
                                                    'projects.template.move_up',
                                                )}
                                                onClick={() => moveStage(i, -1)}
                                            >
                                                <ArrowUp />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="icon"
                                                aria-label={t(
                                                    'projects.template.move_down',
                                                )}
                                                onClick={() => moveStage(i, 1)}
                                            >
                                                <ArrowDown />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="icon"
                                                aria-label={t(
                                                    'projects.template.remove',
                                                )}
                                                onClick={() =>
                                                    patchTemplate({
                                                        stages: current.stages.filter(
                                                            (_, k) => k !== i,
                                                        ),
                                                    })
                                                }
                                            >
                                                <X />
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>

                            <Button
                                type="button"
                                variant="destructive"
                                size="sm"
                                onClick={removeTemplate}
                            >
                                {t('projects.template.remove')}
                            </Button>
                        </div>
                    )}
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                    >
                        {t('projects.template.cancel')}
                    </Button>
                    <Button
                        type="button"
                        disabled={form.processing}
                        onClick={save}
                    >
                        {t('projects.template.save_all')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
