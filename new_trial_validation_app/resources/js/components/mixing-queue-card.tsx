import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { show as mixingShow } from '@/routes/mixings';

export type MixingQueueItem = {
    id: number;
    mixing_code: string;
    product_name: string;
    batch_no: string;
    progress_status: string;
    pending_with: string | null;
};

export function MixingQueueCard({ items }: { items: MixingQueueItem[] }) {
    const { t } = useTranslation();

    if (items.length === 0) {
        return null;
    }

    return (
        <Card>
            <CardContent className="space-y-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 className="font-semibold">
                            {t('trials.mixing_queue.title')}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {t('trials.mixing_queue.description')}
                        </p>
                    </div>
                    <Badge variant="secondary">{items.length}</Badge>
                </div>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Mixing</TableHead>
                            <TableHead>{t('trials.queue.product')}</TableHead>
                            <TableHead>
                                {t('trials.mixing_queue.batch')}
                            </TableHead>
                            <TableHead>{t('trials.queue.status')}</TableHead>
                            <TableHead>
                                <span className="sr-only">
                                    {t('trials.table.actions')}
                                </span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {items.map((m) => (
                            <TableRow key={m.id}>
                                <TableCell className="font-medium whitespace-nowrap">
                                    {m.mixing_code}
                                </TableCell>
                                <TableCell className="max-w-md truncate">
                                    {m.product_name}
                                </TableCell>
                                <TableCell>{m.batch_no}</TableCell>
                                <TableCell>{m.progress_status}</TableCell>
                                <TableCell className="text-right">
                                    <Button size="sm" asChild>
                                        <Link href={mixingShow(m.id).url}>
                                            {t('trials.mixing_queue.action')}
                                        </Link>
                                    </Button>
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    );
}
