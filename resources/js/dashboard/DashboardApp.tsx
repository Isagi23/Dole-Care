import React, { useEffect, useState } from 'react';
import { Calendar, Upload, Plus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { KpiRow } from './KpiRow';
import { ActivityAndStatusRow } from './ActivityAndStatusRow';
import { TimelineAndFeedsRow } from './TimelineAndFeedsRow';
import { MunicipalAnalyticsSection } from './MunicipalAnalyticsSection';
import type { DashboardPayload } from './types';

function getManilaGreeting(): string {
  try {
    const hourStr = new Intl.DateTimeFormat('en-US', {
      timeZone: 'Asia/Manila',
      hour: 'numeric',
      hour12: false,
    }).format(new Date());
    const hour = parseInt(hourStr, 10);
    if (hour < 12) return 'Good morning';
    if (hour < 18) return 'Good afternoon';
    return 'Good evening';
  } catch {
    return 'Welcome back';
  }
}

function formatManilaClock(): string {
  const now = new Date();
  const datePart = new Intl.DateTimeFormat('en-US', {
    timeZone: 'Asia/Manila',
    month: 'short',
    day: '2-digit',
    year: 'numeric',
  }).format(now);
  const timePart = new Intl.DateTimeFormat('en-US', {
    timeZone: 'Asia/Manila',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hour12: true,
  }).format(now);
  return `${datePart} · ${timePart} PHT`;
}

export function DashboardApp({ data }: { data: DashboardPayload }) {
  const [phtClock, setPhtClock] = useState(data.meta.initialPhtClock);
  const [greeting, setGreeting] = useState(getManilaGreeting);

  useEffect(() => {
    const tick = () => {
      setPhtClock(formatManilaClock());
      setGreeting(getManilaGreeting());
    };
    tick();
    const timer = window.setInterval(tick, 1000);
    return () => window.clearInterval(timer);
  }, []);

  return (
    <div className="mx-auto max-w-[1440px] space-y-5">
      {/* Greeting & Primary Action Header */}
      <div className="flex flex-col gap-4 sm:flex-row sm:items-end justify-between">
        <div className="min-w-0">
          <h1 className="text-2xl sm:text-[26px] font-semibold tracking-tight text-foreground leading-tight">
            {greeting}, {data.user.firstName.toLowerCase() === 'system' ? data.user.name : data.user.firstName}
          </h1>
          <p className="mt-1 text-xs text-muted-foreground">
            {data.meta.isTupadOnly
              ? 'TUPAD operations overview — track beneficiary enrollments, active implementations, and duplicate verification across Bukidnon.'
              : 'DOLE-CARE operations overview — track beneficiary enrollments, active implementations, and duplicate verification across Bukidnon.'}
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2 shrink-0">
          {/* Live Date & PHT Pill */}
          <div className="inline-flex h-9 items-center gap-2 rounded-xl border border-border bg-white px-3 text-xs font-medium text-foreground shadow-2xs tabular-nums">
            <Calendar className="h-3.5 w-3.5 text-[#0038A8] shrink-0" />
            <span>{phtClock}</span>
          </div>

          {/* Primary Action CTA */}
          {data.user.canEdit ? (
            <div className="flex items-center gap-2">
              <Button variant="outline" asChild>
                <a href={data.routes.beneficiariesCreate}>
                  <Plus className="h-3.5 w-3.5" />
                  Register
                </a>
              </Button>
              <Button asChild>
                <a href={data.routes.importIndex}>
                  <Upload className="h-3.5 w-3.5" />
                  Import Excel
                </a>
              </Button>
            </div>
          ) : (
            <Button asChild>
              <a href={data.routes.reportsIndex}>View Reports</a>
            </Button>
          )}
        </div>
      </div>

      {/* Row 1: 4 Compact KPI Cards with Segmented Micro-Bar Indicators */}
      <KpiRow data={data} />

      {/* Row 2: Activity Composed Chart (2/3) + Records by Status Donut (1/3) */}
      <ActivityAndStatusRow data={data} />

      {/* Row 3: Project Implementation Timeline (2/3) + Pending Queue & Recent Activity (1/3) */}
      <TimelineAndFeedsRow data={data} />

      {/* Row 4: Bukidnon Municipal Breakdown, Duplicate Distribution & Recent Registrations */}
      <MunicipalAnalyticsSection data={data} />
    </div>
  );
}
