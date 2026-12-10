import React, { useMemo, useState } from 'react';
import {
  Bar,
  CartesianGrid,
  Cell,
  ComposedChart,
  Line,
  Pie,
  PieChart,
  XAxis,
  YAxis,
} from 'recharts';
import { BarChart3, PieChart as PieChartIcon } from 'lucide-react';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';
import {
  ChartContainer,
  ChartTooltip,
  ChartTooltipContent,
  type ChartConfig,
} from '@/components/ui/chart';
import type { DashboardPayload } from './types';

const activityConfig: ChartConfig = {
  registrations: {
    label: 'Registrations',
    color: '#0038A8',
  },
  duplicates: {
    label: 'Duplicates Flagged',
    color: '#CE1126',
  },
};

export function ActivityAndStatusRow({ data }: { data: DashboardPayload }) {
  const [range, setRange] = useState<'30d' | 'year'>('30d');
  const [activeBarIdx, setActiveBarIdx] = useState<number | null>(null);

  const chartSeries = useMemo(() => {
    return range === '30d' ? data.dailyActivity : data.monthlyActivity;
  }, [range, data.dailyActivity, data.monthlyActivity]);

  const peakIndex = useMemo(() => {
    let bestIdx = -1;
    let bestVal = 0;
    chartSeries.forEach((pt, idx) => {
      if (pt.registrations > bestVal) {
        bestVal = pt.registrations;
        bestIdx = idx;
      }
    });
    return bestIdx;
  }, [chartSeries]);

  const totalStatusCount = useMemo(
    () => data.statusBreakdown.reduce((sum, item) => sum + item.value, 0),
    [data.statusBreakdown],
  );

  const statusConfig = useMemo(() => {
    const cfg: ChartConfig = {};
    data.statusBreakdown.forEach((slice) => {
      cfg[slice.key] = { label: slice.label, color: slice.color };
    });
    return cfg;
  }, [data.statusBreakdown]);

  const pieData =
    totalStatusCount > 0
      ? data.statusBreakdown
      : [{ key: 'empty', label: 'No records yet', value: 1, color: '#E2E8F0' }];

  return (
    <section
      aria-label="Beneficiary activity and status distribution"
      className="grid grid-cols-1 gap-4 lg:grid-cols-12"
    >
      {/* Left 2/3: Activity Composed Bar + Line Chart */}
      <Card className="lg:col-span-8">
        <CardHeader className="flex flex-col sm:flex-row sm:items-start justify-between gap-3 pb-2">
          <div className="flex items-start gap-2.5">
            <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-[#EEF3FC] text-[#0038A8]">
              <BarChart3 className="h-4 w-4" strokeWidth={2} />
            </span>
            <div>
              <CardTitle className="text-[15px]">Beneficiary Activity</CardTitle>
              <CardDescription>
                New registrations and flagged duplicate entries over time.
              </CardDescription>
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-3 self-end sm:self-auto shrink-0">
            <div className="flex items-center gap-3.5 text-[11px] font-medium text-muted-foreground">
              <span className="inline-flex items-center gap-1.5">
                <span className="h-2 w-2 rounded-full bg-[#0038A8]" />
                Registrations
              </span>
              <span className="inline-flex items-center gap-1.5">
                <span className="h-2 w-2 rounded-full bg-[#CE1126]" />
                Flagged Duplicates
              </span>
            </div>

            <div
              role="group"
              aria-label="Select activity timeframe"
              className="inline-flex items-center rounded-xl border border-border bg-muted/70 p-0.5 text-xs"
            >
              <button
                type="button"
                onClick={() => {
                  setRange('30d');
                  setActiveBarIdx(null);
                }}
                className={`rounded-lg px-2.5 py-1 text-[11px] font-medium transition cursor-pointer ${
                  range === '30d'
                    ? 'bg-white text-foreground shadow-2xs'
                    : 'text-muted-foreground hover:text-foreground'
                }`}
              >
                Last 30 days
              </button>
              <button
                type="button"
                onClick={() => {
                  setRange('year');
                  setActiveBarIdx(null);
                }}
                className={`rounded-lg px-2.5 py-1 text-[11px] font-medium transition cursor-pointer ${
                  range === 'year'
                    ? 'bg-white text-foreground shadow-2xs'
                    : 'text-muted-foreground hover:text-foreground'
                }`}
              >
                CY {data.meta.currentYear}
              </button>
            </div>
          </div>
        </CardHeader>

        <CardContent className="pt-2">
          <ChartContainer config={activityConfig} className="h-[260px] w-full">
            <ComposedChart
              data={chartSeries}
              margin={{ top: 12, right: 12, left: -16, bottom: 0 }}
              onMouseMove={(state) => {
                if (typeof state?.activeTooltipIndex === 'number') {
                  setActiveBarIdx(state.activeTooltipIndex);
                }
              }}
              onMouseLeave={() => setActiveBarIdx(null)}
            >
              <CartesianGrid
                vertical={false}
                strokeDasharray="3 3"
                stroke="#ECEFF4"
              />
              <XAxis
                dataKey="label"
                axisLine={false}
                tickLine={false}
                tickMargin={10}
                minTickGap={range === '30d' ? 22 : 8}
                fontSize={11}
              />
              <YAxis
                axisLine={false}
                tickLine={false}
                allowDecimals={false}
                fontSize={11}
              />
              <ChartTooltip
                cursor={{ fill: 'rgba(0, 56, 168, 0.04)', radius: 6 }}
                content={
                  <ChartTooltipContent
                    labelFormatter={(lbl) => {
                      const match = chartSeries.find((pt) => pt.label === lbl);
                      return match?.fullDate ?? String(lbl ?? '');
                    }}
                  />
                }
              />
              <Bar
                dataKey="registrations"
                name="Registrations"
                radius={[6, 6, 2, 2]}
                maxBarSize={range === '30d' ? 16 : 28}
              >
                {chartSeries.map((_, idx) => {
                  const isHighlighted =
                    activeBarIdx !== null
                      ? idx === activeBarIdx
                      : idx === peakIndex;
                  return (
                    <Cell
                      key={idx}
                      fill={isHighlighted ? '#0038A8' : '#DCE5F5'}
                    />
                  );
                })}
              </Bar>
              <Line
                type="monotone"
                dataKey="duplicates"
                name="Duplicates Flagged"
                stroke="#CE1126"
                strokeWidth={2}
                dot={false}
                activeDot={{
                  r: 4.5,
                  fill: '#FFFFFF',
                  stroke: '#CE1126',
                  strokeWidth: 2.5,
                }}
              />
            </ComposedChart>
          </ChartContainer>
        </CardContent>
      </Card>

      {/* Right 1/3: Record Status Donut + Breakdown Table */}
      <Card className="lg:col-span-4 flex flex-col justify-between">
        <CardHeader className="pb-2">
          <div className="flex items-start gap-2.5">
            <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-[#FEF9E2] text-[#B47E00]">
              <PieChartIcon className="h-4 w-4" strokeWidth={2} />
            </span>
            <div>
              <CardTitle className="text-[15px]">Records by Status</CardTitle>
              <CardDescription>
                Verification status across active masterlist records.
              </CardDescription>
            </div>
          </div>
        </CardHeader>

        <CardContent className="flex flex-1 flex-col sm:flex-row lg:flex-col 2xl:flex-row items-center justify-between gap-4 pt-2 overflow-hidden">
          <div className="relative h-[156px] w-[156px] shrink-0">
            <ChartContainer config={statusConfig} className="h-full w-full">
              <PieChart>
                <ChartTooltip
                  content={<ChartTooltipContent hideLabel />}
                />
                <Pie
                  data={pieData}
                  dataKey="value"
                  nameKey="label"
                  innerRadius={48}
                  outerRadius={68}
                  paddingAngle={totalStatusCount > 0 ? 2 : 0}
                  stroke="#FFFFFF"
                  strokeWidth={2}
                >
                  {pieData.map((entry) => (
                    <Cell key={entry.key} fill={entry.color} />
                  ))}
                </Pie>
              </PieChart>
            </ChartContainer>

            <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
              <span className="text-xl font-semibold leading-none tracking-tight text-foreground tabular-nums">
                {totalStatusCount.toLocaleString()}
              </span>
              <span className="mt-1 text-[11px] font-medium text-muted-foreground">
                Status Total
              </span>
            </div>
          </div>

          <div className="w-full min-w-0 flex-1 space-y-2">
            {data.statusBreakdown.map((slice) => {
              const pct =
                totalStatusCount > 0
                  ? Math.round((slice.value / totalStatusCount) * 100)
                  : 0;
              return (
                <div
                  key={slice.key}
                  className="flex items-center justify-between gap-2 text-xs min-w-0"
                >
                  <div className="flex items-center gap-2 min-w-0">
                    <span
                      className="h-2 w-2 shrink-0 rounded-full"
                      style={{ backgroundColor: slice.color }}
                    />
                    <span className="truncate text-slate-700 font-medium">
                      {slice.label}
                    </span>
                  </div>
                  <div className="flex items-center gap-2 shrink-0 tabular-nums">
                    <span className="font-semibold text-foreground">
                      {slice.value.toLocaleString()}
                    </span>
                    <span className="w-8 text-right text-[11px] text-muted-foreground">
                      {pct}%
                    </span>
                  </div>
                </div>
              );
            })}
          </div>
        </CardContent>
      </Card>
    </section>
  );
}
