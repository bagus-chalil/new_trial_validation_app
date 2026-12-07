import {
    Bar,
    BarChart,
    CartesianGrid,
    LabelList,
    XAxis,
    YAxis,
} from 'recharts';
import { DrilldownHint } from '@/components/dashboard/drilldown-hint';
import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';
import { useTranslation } from '@/hooks/use-translation';

export type CategoryBarDatum = {
    label: string;
    count: number;
    /** Stored value sent to the drill-down when it differs from the shown label. */
    value?: string;
};

type CategoryBarChartProps = {
    data: CategoryBarDatum[];
    emptyMessage: string;
    /** Makes each bar clickable (dashboard drill-down). */
    onSelect?: (value: string, label: string) => void;
};

// Single-hue horizontal bars: the axis labels already carry each category's
// identity, so a rainbow of categorical colors here would be decorative, not
// informative — see the dataviz skill's "magnitude comparison" guidance.
export function CategoryBarChart({
    data,
    emptyMessage,
    onSelect,
}: CategoryBarChartProps) {
    const { t } = useTranslation();
    const chartConfig = {
        count: {
            label: t('dashboard.charts.count_label'),
            color: 'var(--brand)',
        },
    } satisfies ChartConfig;
    const nonZero = data.filter((row) => row.count > 0);

    if (nonZero.length === 0) {
        return (
            <p className="py-8 text-center text-sm text-muted-foreground">
                {emptyMessage}
            </p>
        );
    }

    return (
        <div className="w-full">
            <ChartContainer
                config={chartConfig}
                className={
                    onSelect
                        ? 'w-full [&_.recharts-rectangle]:cursor-pointer [&_.recharts-yAxis-tick-labels]:cursor-pointer'
                        : 'w-full'
                }
                style={{ height: Math.max(224, nonZero.length * 40) }}
            >
                <BarChart
                    data={nonZero}
                    layout="vertical"
                    margin={{ left: 8, right: 24 }}
                    barCategoryGap="22%"
                >
                    <CartesianGrid horizontal={false} />
                    <XAxis type="number" hide />
                    <YAxis
                        type="category"
                        dataKey="label"
                        tickLine={false}
                        axisLine={false}
                        width={110}
                    />
                    <ChartTooltip
                        cursor={false}
                        content={<ChartTooltipContent hideLabel />}
                    />
                    <Bar
                        dataKey="count"
                        fill="var(--color-count)"
                        radius={4}
                        barSize={26}
                        onClick={
                            onSelect
                                ? (entry: { payload?: CategoryBarDatum }) => {
                                      const row = entry.payload;

                                      if (row) {
                                          onSelect(
                                              row.value ?? row.label,
                                              row.label,
                                          );
                                      }
                                  }
                                : undefined
                        }
                    >
                        <LabelList
                            dataKey="count"
                            position="right"
                            className="fill-foreground"
                            fontSize={12}
                        />
                    </Bar>
                </BarChart>
            </ChartContainer>
            {onSelect && <DrilldownHint />}
        </div>
    );
}
