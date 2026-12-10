import React from 'react';
import {
  Users,
  AlertTriangle,
  Clock,
  FolderKanban,
} from 'lucide-react';
import type { DashboardPayload } from './types';

export function KpiRow({ data }: { data: DashboardPayload }) {
  const { kpis, routes } = data;

  const cards = [
    {
      label: 'Total Beneficiaries Registered',
      value: kpis.totalBeneficiaries,
      subtitle: 'Master profiles across Bukidnon LGUs',
      href: routes.beneficiariesIndex,
      icon: Users,
      borderAccent: 'border-l-[#0038A8]',
      iconBg: 'bg-[#0038A8]',
      hoverTitle: 'group-hover:text-[#0038A8]',
      arrowColor: 'text-[#0038A8]',
    },
    {
      label: 'Total Duplicates Flagged',
      value: kpis.totalDuplicates,
      subtitle: `${kpis.pendingDuplicates.toLocaleString()} pending · ${kpis.resolvedDuplicates.toLocaleString()} cleared / resolved`,
      href: routes.duplicatesIndex,
      icon: AlertTriangle,
      borderAccent: 'border-l-amber-500',
      iconBg: 'bg-amber-500',
      hoverTitle: 'group-hover:text-amber-700',
      arrowColor: 'text-amber-600',
    },
    {
      label: 'Pending Validation Queue',
      value: kpis.pendingDuplicates,
      subtitle: 'Requires Admin or Encoder review & decision',
      href: routes.duplicatesPending,
      icon: Clock,
      borderAccent: 'border-l-[#CE1126]',
      iconBg: 'bg-[#CE1126]',
      hoverTitle: 'group-hover:text-[#CE1126]',
      arrowColor: 'text-[#CE1126]',
    },
    {
      label: 'TUPAD Implementations',
      value: kpis.totalImplementations,
      subtitle: `${kpis.totalAssignedBeneficiaries.toLocaleString()} beneficiaries linked across projects`,
      href: routes.projectsIndex,
      icon: FolderKanban,
      borderAccent: 'border-l-emerald-600',
      iconBg: 'bg-emerald-600',
      hoverTitle: 'group-hover:text-emerald-700',
      arrowColor: 'text-emerald-600',
    },
  ];

  return (
    <section
      aria-label="Key operational metrics"
      className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4"
    >
      {cards.map((item) => {
        const Icon = item.icon;
        return (
          <a
            key={item.label}
            href={item.href}
            className={`group gov-card gov-card-hover p-5 border-l-4 ${item.borderAccent} flex flex-col justify-between h-full transition-all active:scale-[0.98] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0038A8]/40`}
          >
            <div>
              <div className="flex items-start justify-between gap-3 mb-2">
                <p
                  className={`text-sm font-semibold text-slate-700 ${item.hoverTitle} transition-colors leading-snug`}
                >
                  {item.label}
                </p>
                <div
                  className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl ${item.iconBg} text-white shadow-xs`}
                >
                  <Icon className="h-5 w-5" strokeWidth={2} />
                </div>
              </div>
              <p className="text-3xl font-bold text-slate-900 tracking-tight tabular-nums">
                {item.value.toLocaleString()}
              </p>
            </div>
            <div className="mt-3 flex items-center justify-between gap-2 text-xs font-medium text-slate-400 tabular-nums">
              <span className="truncate">{item.subtitle}</span>
              <span
                className={`font-semibold ${item.arrowColor} opacity-0 group-hover:opacity-100 transition-opacity shrink-0`}
                aria-hidden="true"
              >
                &rarr;
              </span>
            </div>
          </a>
        );
      })}
    </section>
  );
}
