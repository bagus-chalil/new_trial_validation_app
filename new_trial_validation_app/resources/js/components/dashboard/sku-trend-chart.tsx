import { CartesianGrid, Line, LineChart, XAxis, YAxis } from 'recharts';
import {
    ChartContainer,
    ChartLegend,
    ChartLegendContent,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';
import { useTranslation } from '@/hooks/use-translation';

export type SkuTrendData = {
    series: { key: string; label: string }[];
    rows: Record<string, number | string>[];
};

// Only the 3 validated categorical slots exist (see resources/css/app.css);
// the backend folds every SKU past the top 3 into one "__other" series, which
// takes the neutral colour instead of a 4th hue.
const SLOT_COLOR_VARS = [
    'var(--chart-categorical-1)',
    'var(--chart-categorical-2)',
    'var(--chart-categorical-3)',
];
const OTHER_COLOR_VAR = 'var(--muted-foreground)';
const OTHER_KEY = '__other';

function periodLabel(period: string, intlLocale: string): string {
    const [year, month, day] = period.split('-').map(Number);

    if (day) {
        return new Intl.DateTimeFormat(intlLocale, {
            day: 'numeric',
            month: 'short',
        }).format(new Date(year, month - 1, day));
    }

    return new Intl.DateTimeFormat(intlLocale, {
        month: 'short',
        year: 'numeric',
    }).format(new Date(year, month - 1, 1));
}

export function SkuTrendChart({
    data,
    emptyMessage,
}: {
    data: SkuTrendData;
    emptyMessage: string;
}) {
    const { t, intlLocale } = useTranslation();

    if (data.series.length === 0) {
        return <p className="text-sm text-muted-foreground">{emptyMessage}</p>;
    }

    // One config entry per series: the legend/tooltip resolve labels through
    // this object, and the SKU keys are only known at runtime.
    const chartConfig: ChartConfig = {};
    data.series.forEach((serie, index) => {
        const isOther = serie.key === OTHER_KEY;
        chartConfig[serie.key] = {
            label: isOther ? t('dashboard.charts.other') : serie.label,
            color: isOther ? OTHER_COLOR_VAR : SLOT_COLOR_VARS[index],
        };
    });

    const rows = data.rows.map((row) => ({
        ...row,
        label: periodLabel(String(row.period), intlLocale),
    }));

    return (
        <ChartContainer config={chartConfig} className="h-64 w-full">
            <LineChart data={rows} margin={{ left: 0, right: 12 }}>
                <CartesianGrid vertical={false} />
                <XAxis
                    dataKey="label"
                    tickLine={false}
                    axisLine={false}
                    tickMargin={8}
                />
                <YAxis
                    allowDecimals={false}
                    tickLine={false}
                    axisLine={false}
                    width={36}
                />
                <ChartTooltip
                    cursor={false}
                    content={<ChartTooltipContent indicator="line" />}
                />
                <ChartLegend content={<ChartLegendContent />} />
                {data.series.map((serie) => (
                    <Line
                        key={serie.key}
                        dataKey={serie.key}
                        type="monotone"
                        stroke={`var(--color-${serie.key})`}
                        strokeWidth={2}
                        dot={{ r: 3 }}
                    />
                ))}
            </LineChart>
        </ChartContainer>
    );
}
