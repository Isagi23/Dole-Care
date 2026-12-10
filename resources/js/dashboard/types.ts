export interface DailyActivityPoint {
  dateKey: string;
  label: string;
  fullDate: string;
  registrations: number;
  duplicates: number;
}

export interface MonthlyActivityPoint {
  label: string;
  fullDate: string;
  registrations: number;
  duplicates: number;
}

export interface StatusSlice {
  key: string;
  label: string;
  value: number;
  color: string;
}

export interface TimelineProject {
  id: number;
  name: string;
  municipality: string;
  year: number;
  implementationType: string;
  acpPartnerName: string | null;
  startDate: string | null;
  endDate: string | null;
  implementationDays: number | null;
  enrolled: number;
  target: number;
  url: string;
}

export interface PendingDuplicateItem {
  id: number;
  score: number;
  isHousehold: boolean;
  beneficiaryName: string;
  matchedName: string;
  dateLabel: string;
  url: string;
}

export interface RecentActivityItem {
  id: number;
  actorName: string;
  actorInitials: string;
  action: string;
  description: string;
  timeAgo: string;
  timestampPht: string;
}

export interface RecentBeneficiaryItem {
  id: number;
  fullName: string;
  municipality: string;
  barangay: string;
  dateOfBirth: string;
  encodedBy: string;
  url: string;
}

export interface MunicipalPoint {
  municipality: string;
  beneficiaries: number;
  duplicates: number;
}

export interface DashboardPayload {
  user: {
    name: string;
    firstName: string;
    role: string;
    canEdit: boolean;
    isAdmin: boolean;
  };
  meta: {
    currentYear: number;
    isTupadOnly: boolean;
    todayIso: string;
    todayLabel: string;
    dateRangeLabel: string;
    initialPhtClock: string;
  };
  routes: {
    beneficiariesIndex: string;
    beneficiariesCreate: string;
    projectsIndex: string;
    projectsCreate: string;
    importIndex: string;
    duplicatesIndex: string;
    duplicatesPending: string;
    auditIndex: string;
    reportsIndex: string;
  };
  kpis: {
    totalBeneficiaries: number;
    cleanRecords: number;
    pendingDuplicates: number;
    totalDuplicates: number;
    resolvedDuplicates: number;
    totalImplementations: number;
    totalAssignedBeneficiaries: number;
    deltas: {
      beneficiaries: number | null;
      pendingDuplicates: number | null;
      implementations: number | null;
      cleanShare: number;
    };
  };
  pendingRiskBands: {
    exact: number;
    high: number;
    moderate: number;
    low: number;
  };
  dailyActivity: DailyActivityPoint[];
  monthlyActivity: MonthlyActivityPoint[];
  statusBreakdown: StatusSlice[];
  timelineProjects: TimelineProject[];
  recentDuplicates: PendingDuplicateItem[];
  recentAuditLogs: RecentActivityItem[];
  municipalBreakdown: MunicipalPoint[];
  municipalDuplicateDistribution: Array<{ name: string; value: number }>;
  recentBeneficiaries: RecentBeneficiaryItem[];
}
