import React from 'react';
import {
  Bar,
  BarChart,
  CartesianGrid,
  Cell,
  Pie,
  PieChart,
  XAxis,
  YAxis,
} from 'recharts';
import { MapPin, ArrowRight } from 'lucide-react';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Button } from '@/components/ui/button';
import {
  ChartContainer,
  ChartTooltip,
  ChartTooltipContent,
  type ChartConfig,
} from '@/components/ui/chart';
import type { DashboardPayload } from './types';

const municipalConfig: ChartConfig = {
  beneficiaries: {
    label: 'Beneficiaries',
    color: '#0038A8',
  },
  duplicates: {
    label: 'Flagged Duplicates',
    color: '#CE1126',
  },
};

const distPalette = [
  '#0038A8',
  '#CE1126',
  '#D99B00',
  '#3B69C2',
  '#E05263',
  '#64748B',
  '#94A3B8',
];

export function MunicipalAnalyticsSection({
  data,
}: {
  data: DashboardPayload;
}) {
  const activeMunicipalities = data.municipalBreakdown.filter(
    (m) => m.beneficiaries > 0 || m.duplicates > 0,
  );
  const displayMunicipalities =
    activeMunicipalities.length > 0
      ? activeMunicipalities
      : data.municipalBreakdown.slice(0, 10);

  const dupDistTotal = data.municipalDuplicateDistribution.reduce(
    (sum, item) => sum + item.value,
    0,
  );

  const dupDistConfig: ChartConfig = {};
  data.municipalDuplicateDistribution.forEach((item, idx) => {
    dupDistConfig[item.name] = {
      label: item.name,
      color: distPalette[idx % distPalette.length],
    };
  });

  return (
    <section aria-label="Municipal Breakdown and Duplicate Distribution">
      <Card>
        <Tabs defaultValue="municipal" className="gap-0">
          <CardHeader className="flex flex-col md:flex-row md:items-center justify-between gap-3 border-b border-border pb-4">
            <div className="flex items-start gap-2.5">
              <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-[#EEF3FC] text-[#0038A8]">
                <MapPin className="h-4 w-4" strokeWidth={2} />
              </span>
              <div>
                <CardTitle className="text-[15px]">
                  Bukidnon LGU Analytics
                </CardTitle>
                <CardDescription>
                  Municipal Breakdown, Duplicate Distribution, and Recent Registrations across Bukidnon.
                </CardDescription>
              </div>
            </div>

            <TabsList className="h-auto w-full flex-wrap justify-start gap-1 md:w-fit md:flex-nowrap">
              <TabsTrigger value="municipal">Municipal Breakdown</TabsTrigger>
              <TabsTrigger value="duplicates">Duplicate Distribution</TabsTrigger>
              <TabsTrigger value="recent">Recent Registrations</TabsTrigger>
            </TabsList>
          </CardHeader>

          {/* Tab 1: Municipal Breakdown Bar Chart */}
          <TabsContent value="municipal">
            <CardContent className="pt-5">
              <div className="mb-3 flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                <span>
                  Total Beneficiaries per Municipality compared with flagged duplicates.
                </span>
                <div className="flex items-center gap-4">
                  <span className="inline-flex items-center gap-1.5 font-medium text-foreground">
                    <span className="h-2.5 w-2.5 rounded-xs bg-[#0038A8]" />
                    Beneficiaries
                  </span>
                  <span className="inline-flex items-center gap-1.5 font-medium text-foreground">
                    <span className="h-2.5 w-2.5 rounded-xs bg-[#CE1126]" />
                    Flagged Duplicates
                  </span>
                </div>
              </div>

              <div id="chartMunicipalBeneficiaries">
              <ChartContainer config={municipalConfig} className="h-[270px] w-full">
                <BarChart
                  data={displayMunicipalities}
                  margin={{ top: 8, right: 12, left: -14, bottom: 24 }}
                >
                  <CartesianGrid
                    vertical={false}
                    strokeDasharray="3 3"
                    stroke="#ECEFF4"
                  />
                  <XAxis
                    dataKey="municipality"
                    axisLine={false}
                    tickLine={false}
                    interval={0}
                    angle={-22}
                    textAnchor="end"
                    height={54}
                    fontSize={11}
                  />
                  <YAxis
                    axisLine={false}
                    tickLine={false}
                    allowDecimals={false}
                    fontSize={11}
                  />
                  <ChartTooltip
                    cursor={{ fill: 'rgba(0, 56, 168, 0.04)' }}
                    content={<ChartTooltipContent />}
                  />
                  <Bar
                    dataKey="beneficiaries"
                    name="Beneficiaries"
                    fill="#0038A8"
                    radius={[5, 5, 0, 0]}
                    maxBarSize={26}
                  />
                  <Bar
                    dataKey="duplicates"
                    name="Flagged Duplicates"
                    fill="#CE1126"
                    radius={[5, 5, 0, 0]}
                    maxBarSize={26}
                  />
                </BarChart>
              </ChartContainer>
              </div>

              {/* Duplication Risk Level Reference Legend (flush hairline footer, no nested card) */}
              <div className="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-border pt-3.5 text-[11px]">
                <span className="font-semibold text-foreground">Duplication Risk Level</span>
                <div className="flex flex-wrap items-center gap-3 text-muted-foreground tabular-nums">
                  <span className="inline-flex items-center gap-1.5">
                    <span className="h-2 w-2 rounded-full bg-[#CE1126]" />
                    <strong className="text-foreground">100%</strong> Exact ({data.pendingRiskBands.exact})
                  </span>
                  <span className="inline-flex items-center gap-1.5">
                    <span className="h-2 w-2 rounded-full bg-[#D99B00]" />
                    <strong className="text-foreground">85%–99%</strong> High ({data.pendingRiskBands.high})
                  </span>
                  <span className="inline-flex items-center gap-1.5">
                    <span className="h-2 w-2 rounded-full bg-[#0038A8]" />
                    <strong className="text-foreground">70%–84%</strong> Moderate ({data.pendingRiskBands.moderate})
                  </span>
                  <span className="inline-flex items-center gap-1.5">
                    <span className="h-2 w-2 rounded-full bg-slate-400" />
                    <strong className="text-foreground">&lt;70%</strong> Household ({data.pendingRiskBands.low})
                  </span>
                </div>
              </div>
            </CardContent>
          </TabsContent>

          {/* Tab 2: Duplicate Distribution by Municipality */}
          <TabsContent value="duplicates">
            <CardContent className="pt-5" id="chartMunicipalDuplicates">
              {dupDistTotal === 0 ? (
                <div className="rounded-xl border border-dashed border-border bg-muted/30 py-10 text-center text-xs text-muted-foreground">
                  No active duplicate flags across Bukidnon municipalities right now.
                </div>
              ) : (
                <div className="grid grid-cols-1 gap-6 md:grid-cols-12 items-center">
                  <div className="md:col-span-5 flex justify-center">
                    <div className="relative h-[220px] w-[220px]">
                      <ChartContainer
                        config={dupDistConfig}
                        className="h-full w-full"
                      >
                        <PieChart>
                          <ChartTooltip
                            content={<ChartTooltipContent hideLabel />}
                          />
                          <Pie
                            data={data.municipalDuplicateDistribution}
                            dataKey="value"
                            nameKey="name"
                            innerRadius={62}
                            outerRadius={92}
                            paddingAngle={2}
                            stroke="#FFFFFF"
                            strokeWidth={2}
                          >
                            {data.municipalDuplicateDistribution.map(
                              (entry, idx) => (
                                <Cell
                                  key={entry.name}
                                  fill={distPalette[idx % distPalette.length]}
                                />
                              ),
                            )}
                          </Pie>
                        </PieChart>
                      </ChartContainer>
                      <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
                        <span className="text-2xl font-semibold text-foreground tabular-nums">
                          {dupDistTotal.toLocaleString()}
                        </span>
                        <span className="text-[11px] text-muted-foreground">
                          Flags
                        </span>
                      </div>
                    </div>
                  </div>

                  <div className="md:col-span-7 space-y-2.5">
                    {data.municipalDuplicateDistribution.map((entry, idx) => {
                      const pct = Math.round((entry.value / dupDistTotal) * 100);
                      const barColor = distPalette[idx % distPalette.length];
                      return (
                        <div key={entry.name} className="space-y-1">
                          <div className="flex items-center justify-between text-xs">
                            <span className="flex items-center gap-2 font-medium text-foreground">
                              <span
                                className="h-2.5 w-2.5 rounded-full"
                                style={{ backgroundColor: barColor }}
                              />
                              {entry.name}
                            </span>
                            <span className="tabular-nums text-muted-foreground">
                              <strong className="font-semibold text-foreground">
                                {entry.value.toLocaleString()}
                              </strong>{' '}
                              ({pct}%)
                            </span>
                          </div>
                          <div className="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                            <div
                              className="h-full rounded-full"
                              style={{
                                width: `${pct}%`,
                                backgroundColor: barColor,
                              }}
                            />
                          </div>
                        </div>
                      );
                    })}
                  </div>
                </div>
              )}
            </CardContent>
          </TabsContent>

          {/* Tab 3: Recent Registrations Table */}
          <TabsContent value="recent">
            <CardContent className="pt-4">
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead>
                    <tr className="border-b border-border text-[11px] font-medium text-muted-foreground">
                      <th className="py-2.5 pr-4">Beneficiary Name</th>
                      <th className="py-2.5 px-4">Municipality</th>
                      <th className="py-2.5 px-4">Date of Birth</th>
                      <th className="py-2.5 px-4 hidden md:table-cell">
                        Encoded By
                      </th>
                      <th className="py-2.5 pl-4 text-right">Action</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border/70">
                    {data.recentBeneficiaries.length === 0 ? (
                      <tr>
                        <td
                          colSpan={5}
                          className="py-8 text-center text-muted-foreground"
                        >
                          No beneficiaries registered yet.
                        </td>
                      </tr>
                    ) : (
                      data.recentBeneficiaries.map((ben) => (
                        <tr
                          key={ben.id}
                          className="hover:bg-muted/30 transition-colors"
                        >
                          <td className="py-2.5 pr-4 font-medium text-foreground">
                            <a
                              href={ben.url}
                              className="hover:text-[#0038A8] hover:underline"
                            >
                              {ben.fullName}
                            </a>
                          </td>
                          <td className="py-2.5 px-4 text-slate-600">
                            {ben.municipality}
                          </td>
                          <td className="py-2.5 px-4 text-slate-600 tabular-nums">
                            {ben.dateOfBirth}
                          </td>
                          <td className="py-2.5 px-4 text-muted-foreground hidden md:table-cell">
                            {ben.encodedBy}
                          </td>
                          <td className="py-2.5 pl-4 text-right">
                            <Button
                              variant="outline"
                              size="sm"
                              className="h-7 px-2.5 text-[11px]"
                              asChild
                            >
                              <a href={ben.url}>
                                View
                                <ArrowRight className="h-3 w-3" />
                              </a>
                            </Button>
                          </td>
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
              </div>
              <div className="mt-4 flex justify-end">
                <Button variant="outline" size="sm" asChild>
                  <a href={data.routes.beneficiariesIndex}>
                    Open Full Beneficiary Registry
                    <ArrowRight className="h-3.5 w-3.5" />
                  </a>
                </Button>
              </div>
            </CardContent>
          </TabsContent>
        </Tabs>
      </Card>
    </section>
  );
}
