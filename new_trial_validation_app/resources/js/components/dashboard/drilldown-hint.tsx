import { MousePointerClick } from 'lucide-react';
import { useTranslation } from '@/hooks/use-translation';

/** Small caption under a chart whose categories open the drill-down list. */
export function DrilldownHint() {
    const { t } = useTranslation();

    return (
        <p className="mt-1 flex items-center gap-1 text-[11px] text-muted-foreground print:hidden">
            <MousePointerClick className="size-3" />
            {t('dashboard.drilldown.hint')}
        </p>
    );
}
