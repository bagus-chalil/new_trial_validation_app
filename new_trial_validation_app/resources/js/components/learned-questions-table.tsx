import BotQuestionController from '@/actions/App/Http/Controllers/Admin/BotQuestionController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/hooks/use-translation';

export type LearnedRow = {
    id: number;
    question?: string;
    meaning?: string;
    source?: string;
    used_count?: number;
    created_at?: string;
};

/** What the bot taught itself, in plain words, with a way to make it forget. */
export function LearnedQuestionsTable({
    rows,
}: {
    readonly rows: LearnedRow[];
}) {
    const { t, formatDate } = useTranslation();
    const l = (key: string, params?: Record<string, string>) =>
        t(`admin.bot_questions.learned.${key}`, params);

    return (
        <Table>
            <TableHeader>
                <TableRow>
                    <TableHead>{t('admin.bot_questions.question')}</TableHead>
                    <TableHead>{l('meaning')}</TableHead>
                    <TableHead>{l('source')}</TableHead>
                    <TableHead>{l('used')}</TableHead>
                    <TableHead>{l('since')}</TableHead>
                    <TableHead>{t('admin.bot_questions.action')}</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.map((row) => (
                    <TableRow key={row.id}>
                        <TableCell className="whitespace-normal">
                            {row.question}
                        </TableCell>
                        <TableCell className="whitespace-normal">
                            {row.meaning}
                        </TableCell>
                        <TableCell>
                            <Badge variant="outline">
                                {l(`sources.${row.source}`)}
                            </Badge>
                        </TableCell>
                        <TableCell>{row.used_count}×</TableCell>
                        <TableCell>
                            {formatDate(row.created_at ?? '')}
                        </TableCell>
                        <TableCell>
                            <ConfirmDialog
                                trigger={
                                    <Button size="sm" variant="outline">
                                        {l('forget')}
                                    </Button>
                                }
                                title={l('forget_title')}
                                description={l('forget_description', {
                                    question: row.question ?? '',
                                })}
                                confirmLabel={l('forget')}
                                formProps={BotQuestionController.forgetMemory.form(
                                    row.id,
                                )}
                            />
                        </TableCell>
                    </TableRow>
                ))}
                {rows.length === 0 && (
                    <TableRow>
                        <TableCell
                            colSpan={6}
                            className="p-4 text-center whitespace-normal text-muted-foreground"
                        >
                            {l('empty')}
                        </TableCell>
                    </TableRow>
                )}
            </TableBody>
        </Table>
    );
}
