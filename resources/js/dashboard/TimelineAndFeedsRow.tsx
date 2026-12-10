import React, { useMemo, useState } from 'react';
import {
  CalendarClock,
  FolderKanban,
  AlertCircle,
  Activity,
  CheckCircle2,
  MapPin,
  Calendar,
  ArrowUpRight,
  Clock,
} from 'lucide-react';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import type { DashboardPayload, TimelineProject } from './types';

type ProjectPhase = 'all' | 'ongoing' | 'upcoming' | 'completed';

function formatReadableDate(iso: string | null): string {
  if (!iso) return 'TBD';
  const d = new Date(iso + 'T00:00:00');
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleDateString('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  });
}

function getProjectPhase(
  project: TimelineProject,
  todayIso: string,
): Exclude<ProjectPhase, 'all'> {
  if (!project.startDate && !project.endDate) return 'ongoing';
  if (project.startDate && project.startDate > todayIso) return 'upcoming';
  if (project.endDate && project.endDate < todayIso) return 'completed';
  return 'ongoing';
}

export function TimelineAndFeedsRow({ data }: { data: DashboardPayload }) {
  const [phaseFilter, setPhaseFilter] = useState<ProjectPhase>('all');

  const projectsWithPhase = useMemo(() => {
    return data.timelineProjects.map((project) => ({
      ...project,
      phase: getProjectPhase(project, data.meta.todayIso),
    }));
  }, [data.timelineProjects, data.meta.todayIso]);

  const filteredProjects = useMemo(() => {
    if (phaseFilter === 'all') return projectsWithPhase;
    return projectsWithPhase.filter((p) => p.phase === phaseFilter);
  }, [projectsWithPhase, phaseFilter]);

  const phaseCounts = useMemo(() => {
    return {
      all: projectsWithPhase.length,
      ongoing: projectsWithPhase.filter((p) => p.phase === 'ongoing').length,
      upcoming: projectsWithPhase.filter((p) => p.phase === 'upcoming').length,
      completed: projectsWithPhase.filter((p) => p.phase === 'completed').length,
    };
  }, [projectsWithPhase]);

  const phaseMeta = {
    ongoing: {
      label: 'Ongoing',
      dot: 'bg-[#0038A8] ring-4 ring-[#EEF3FC]',
      badge: 'default' as const,
      bar: '#0038A8',
    },
    upcoming: {
      label: 'Upcoming',
      dot: 'bg-[#D99B00] ring-4 ring-[#FEF9E2]',
      badge: 'warning' as const,
      bar: '#D99B00',
    },
    completed: {
      label: 'Completed',
      dot: 'bg-emerald-600 ring-4 ring-emerald-50',
      badge: 'success' as const,
      bar: '#059669',
    },
  };

  return (
    <section
      aria-label="Project timeline and operational queues"
      className="grid grid-cols-1 gap-4 lg:grid-cols-12"
    >
      {/* Left 2/3: Clean Vertical Milestone Project Timeline */}
      <Card className="lg:col-span-8 flex flex-col">
        <CardHeader className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-border pb-4">
          <div className="flex items-start gap-2.5">
            <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-[#EEF3FC] text-[#0038A8]">
              <CalendarClock className="h-4 w-4" strokeWidth={2} />
            </span>
            <div>
              <CardTitle className="text-[15px]">
                Project Implementations Timeline
              </CardTitle>
              <CardDescription>
                Schedule, duration, and beneficiary enrollment progress across active TUPAD projects.
              </CardDescription>
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-1.5">
            {(
              [
                ['all', 'All'],
                ['ongoing', 'Ongoing'],
                ['upcoming', 'Upcoming'],
                ['completed', 'Completed'],
              ] as const
            ).map(([key, label]) => (
              <button
                key={key}
                type="button"
                onClick={() => setPhaseFilter(key)}
                className={`inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-[11px] font-medium transition cursor-pointer ${
                  phaseFilter === key
                    ? 'bg-[#0038A8] text-white shadow-2xs'
                    : 'bg-muted/70 text-muted-foreground hover:bg-muted hover:text-foreground'
                }`}
              >
                <span>{label}</span>
                <span className="tabular-nums opacity-80">
                  ({phaseCounts[key]})
                </span>
              </button>
            ))}

            <Button variant="outline" size="sm" className="h-7 px-2.5 text-[11px] ml-1" asChild>
              <a href={data.routes.projectsIndex}>View all</a>
            </Button>
          </div>
        </CardHeader>

        <CardContent className="flex-1 pt-5">
          {filteredProjects.length === 0 ? (
            <div className="flex flex-col items-center justify-center rounded-xl border border-dashed border-border bg-muted/30 py-12 px-4 text-center">
              <FolderKanban className="h-8 w-8 text-muted-foreground/60 mb-2" />
              <p className="text-sm font-semibold text-foreground">
                {phaseFilter === 'all'
                  ? 'No project implementations scheduled yet'
                  : `No ${phaseFilter} implementations`}
              </p>
              <p className="mt-1 text-xs text-muted-foreground max-w-sm">
                {phaseFilter === 'all'
                  ? 'Create a TUPAD project or import an Annex D roster to track implementation schedules here.'
                  : 'Switch filter tabs or create a new project implementation.'}
              </p>
              {data.user.canEdit && phaseFilter === 'all' && (
                <Button size="sm" className="mt-4" asChild>
                  <a href={data.routes.projectsCreate}>Create Project</a>
                </Button>
              )}
            </div>
          ) : (
            <div className="relative pl-5 space-y-3.5 before:absolute before:left-[7px] before:top-3 before:bottom-3 before:w-[1.5px] before:bg-border">
              {filteredProjects.map((project) => {
                const meta = phaseMeta[project.phase];
                const pct =
                  project.target > 0
                    ? Math.min(
                        100,
                        Math.round((project.enrolled / project.target) * 100),
                      )
                    : project.enrolled > 0
                      ? 100
                      : 0;
                const isAcp = project.implementationType
                  .toLowerCase()
                  .includes('acp');

                return (
                  <div key={project.id} className="relative">
                    {/* Vertical Timeline Node Dot */}
                    <span
                      className={`absolute -left-5 top-5 h-3.5 w-3.5 rounded-full border-2 border-white ${meta.dot}`}
                      aria-hidden="true"
                    />

                    <a
                      href={project.url}
                      className="group block rounded-xl border border-border bg-white p-4 transition-all hover:border-[#0038A8]/35 hover:shadow-[0_4px_14px_-4px_rgba(0,56,168,0.12)]"
                    >
                      <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        {/* Left: Title + Metadata */}
                        <div className="min-w-0 flex-1 space-y-1.5">
                          <div className="flex flex-wrap items-center gap-2">
                            <h3 className="text-sm font-semibold text-foreground group-hover:text-[#0038A8] transition-colors truncate">
                              {project.name}
                            </h3>
                            <Badge variant={meta.badge}>{meta.label}</Badge>
                            <Badge variant="outline" className="text-[10px]">
                              {isAcp && project.acpPartnerName
                                ? `ACP · ${project.acpPartnerName}`
                                : project.implementationType}
                            </Badge>
                          </div>

                          <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
                            <span className="inline-flex items-center gap-1">
                              <MapPin className="h-3.5 w-3.5 text-slate-400" />
                              {project.municipality || 'Bukidnon'}
                            </span>
                            <span className="inline-flex items-center gap-1 tabular-nums">
                              <Calendar className="h-3.5 w-3.5 text-slate-400" />
                              {project.startDate
                                ? `${formatReadableDate(project.startDate)} – ${formatReadableDate(project.endDate)}`
                                : `CY ${project.year}`}
                            </span>
                            {project.implementationDays ? (
                              <span className="inline-flex items-center gap-1 tabular-nums">
                                <Clock className="h-3.5 w-3.5 text-slate-400" />
                                {project.implementationDays}{' '}
                                {project.implementationDays === 1 ? 'day' : 'days'}
                              </span>
                            ) : null}
                          </div>
                        </div>

                        {/* Right: Enrollment Progress Bar + Arrow */}
                        <div className="flex items-center gap-4 md:w-52 shrink-0">
                          <div className="flex-1 space-y-1.5">
                            <div className="flex items-center justify-between text-[11px] tabular-nums">
                              <span className="font-medium text-foreground">
                                {project.enrolled.toLocaleString()}
                                {project.target > 0
                                  ? ` / ${project.target.toLocaleString()}`
                                  : ''}{' '}
                                <span className="text-muted-foreground font-normal">
                                  bens
                                </span>
                              </span>
                              <span className="font-semibold text-foreground">
                                {pct}%
                              </span>
                            </div>
                            <div className="h-2 w-full overflow-hidden rounded-full bg-muted">
                              <div
                                className="h-full rounded-full transition-all duration-300"
                                style={{
                                  width: `${pct}%`,
                                  backgroundColor: meta.bar,
                                }}
                              />
                            </div>
                          </div>

                          <ArrowUpRight className="h-4 w-4 text-muted-foreground group-hover:text-[#0038A8] transition-colors shrink-0" />
                        </div>
                      </div>
                    </a>
                  </div>
                );
              })}
            </div>
          )}
        </CardContent>
      </Card>

      {/* Right 1/3: Stacked Pending Queue + Recent Activity */}
      <div className="lg:col-span-4 flex flex-col gap-4">
        {/* Card A: Pending Review Queue */}
        <Card className="flex-1">
          <CardHeader className="flex flex-row items-center justify-between gap-2 pb-2.5">
            <div className="flex items-center gap-2 min-w-0">
              <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-[#FDF1F2] text-[#CE1126]">
                <AlertCircle className="h-4 w-4" strokeWidth={2} />
              </span>
              <CardTitle className="text-[14px] truncate">
                Pending Duplicate Queue
              </CardTitle>
            </div>
            {data.user.canEdit && (
              <Button variant="outline" size="sm" className="h-7 px-2.5 text-[11px]" asChild>
                <a href={data.routes.duplicatesPending}>View all</a>
              </Button>
            )}
          </CardHeader>

          <CardContent className="pt-0">
            {data.recentDuplicates.length === 0 ? (
              <div className="flex items-center gap-3 rounded-xl border border-emerald-200/80 bg-emerald-50/50 p-3.5">
                <CheckCircle2 className="h-5 w-5 text-emerald-600 shrink-0" />
                <div>
                  <p className="text-xs font-semibold text-foreground">
                    Queue is clear
                  </p>
                  <p className="text-[11px] text-muted-foreground">
                    No pending duplicate flags awaiting review.
                  </p>
                </div>
              </div>
            ) : (
              <div className="divide-y divide-border/80">
                {data.recentDuplicates.slice(0, 4).map((flag) => {
                  const badgeVariant =
                    flag.score >= 100
                      ? 'destructive'
                      : flag.score >= 85
                        ? 'warning'
                        : 'secondary';

                  return (
                    <a
                      key={flag.id}
                      href={flag.url}
                      className="flex items-center justify-between gap-3 py-2.5 first:pt-1 last:pb-0 group"
                    >
                      <div className="flex items-center gap-2.5 min-w-0">
                        <Badge
                          variant={badgeVariant}
                          className="w-12 justify-center tabular-nums font-semibold"
                        >
                          {flag.score}%
                        </Badge>
                        <div className="min-w-0">
                          <p className="truncate text-xs font-semibold text-foreground group-hover:text-[#0038A8]">
                            {flag.beneficiaryName}
                          </p>
                          <p className="truncate text-[11px] text-muted-foreground">
                            {flag.isHousehold ? 'Household with ' : 'Matches '}
                            {flag.matchedName}
                          </p>
                        </div>
                      </div>
                      <span className="text-[10px] text-muted-foreground whitespace-nowrap shrink-0 tabular-nums">
                        {flag.dateLabel}
                      </span>
                    </a>
                  );
                })}
              </div>
            )}
          </CardContent>
        </Card>

        {/* Card B: Recent System Activity */}
        <Card className="flex-1">
          <CardHeader className="flex flex-row items-center justify-between gap-2 pb-2.5">
            <div className="flex items-center gap-2 min-w-0">
              <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-[#EEF3FC] text-[#0038A8]">
                <Activity className="h-4 w-4" strokeWidth={2} />
              </span>
              <CardTitle className="text-[14px] truncate">
                Recent Activity
              </CardTitle>
            </div>
            <Button variant="outline" size="sm" className="h-7 px-2.5 text-[11px]" asChild>
              <a
                href={
                  data.user.isAdmin
                    ? data.routes.auditIndex
                    : data.routes.beneficiariesIndex
                }
              >
                View all
              </a>
            </Button>
          </CardHeader>

          <CardContent className="pt-0">
            {data.recentAuditLogs.length === 0 ? (
              <p className="py-4 text-center text-xs text-muted-foreground">
                No recent system activity recorded yet.
              </p>
            ) : (
              <div className="divide-y divide-border/80">
                {data.recentAuditLogs.slice(0, 4).map((log) => {
                  const cleanDesc = log.description
                    .replace(new RegExp(`^(User\\s+)?${log.actorName.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\s*`, 'i'), '')
                    .trim();

                  return (
                  <div
                    key={log.id}
                    className="flex items-start justify-between gap-2.5 py-2.5 first:pt-1 last:pb-0"
                  >
                    <div className="flex items-start gap-2.5 min-w-0">
                      <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-secondary text-[10px] font-semibold text-[#0038A8] border border-border">
                        {log.actorInitials}
                      </span>
                      <div className="min-w-0">
                        <p className="text-xs font-medium text-foreground leading-snug line-clamp-2">
                          <span className="font-semibold">{log.actorName}</span>{' '}
                          <span className="text-muted-foreground font-normal">
                            {cleanDesc || log.description}
                          </span>
                        </p>
                        <p className="mt-0.5 text-[10px] text-muted-foreground uppercase tracking-wide">
                          {log.action.replace(/_/g, ' ')}
                        </p>
                      </div>
                    </div>
                    <span
                      title={log.timestampPht}
                      className="text-[10px] text-muted-foreground whitespace-nowrap shrink-0 tabular-nums mt-0.5"
                    >
                      {log.timeAgo}
                    </span>
                  </div>
                  );
                })}
              </div>
            )}
          </CardContent>
        </Card>
      </div>
    </section>
  );
}
