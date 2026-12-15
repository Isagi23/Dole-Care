<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>DOLE-CARE — Beneficiaries Masterlist Report</title>
    <style>
        @page { margin: 20px 25px; }
        body { font-family: sans-serif; font-size: 8px; color: #0f172a; margin: 0; padding: 0; }
        .header { text-align: center; margin-bottom: 10px; border-bottom: 2px solid #1e3a8a; padding-bottom: 6px; }
        .header h1 { font-size: 13px; margin: 0; color: #1e3a8a; font-weight: bold; text-transform: uppercase; }
        .header h2 { font-size: 10px; margin: 2px 0; color: #334155; font-weight: bold; }
        .header p { margin: 1px 0; color: #64748b; font-size: 7.5px; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; table-layout: fixed; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th { background-color: #1e3a8a; color: #ffffff; text-align: left; padding: 4px; font-weight: bold; font-size: 7.5px; border: 1px solid #1e3a8a; text-transform: uppercase; word-wrap: break-word; }
        td { padding: 3.5px 4px; border: 1px solid #cbd5e1; font-size: 7px; vertical-align: middle; word-wrap: break-word; overflow: hidden; }
        tr:nth-child(even) { background-color: #f8fafc; }
        .badge { display: inline-block; padding: 1px 3px; border-radius: 2px; font-size: 6.5px; font-weight: bold; background: #e0f2fe; color: #0369a1; }
        .risk-exact { color: #dc2626; font-weight: bold; }
        .risk-high { color: #ea580c; font-weight: bold; }
        .risk-mod { color: #d97706; font-weight: bold; }
        .risk-clean { color: #16a34a; }
        .footer { margin-top: 10px; text-align: right; font-size: 7px; color: #94a3b8; border-top: 1px solid #e2e8f0; padding-top: 4px; }
    </style>
</head>
<body>
    {{-- DOLE Centered Header Banner with Official Seal Logo --}}
    <div style="text-align: center; margin-bottom: 6px; border-bottom: 2px solid #1e3a8a; padding-bottom: 6px;">
        <table align="center" style="margin-left: auto; margin-right: auto; width: auto; border: none; border-collapse: collapse;">
            <tr>
                @if(!empty($logoSrc))
                <td style="border: none; vertical-align: middle; padding: 0 12px 0 0; text-align: center;">
                    <img src="{{ $logoSrc }}" style="height: 52px; width: 52px;" alt="DOLE Logo">
                </td>
                @endif
                <td style="border: none; vertical-align: middle; text-align: center; padding: 0;">
                    <div style="font-size: 8.5px; font-weight: bold; color: #475569; text-transform: uppercase; letter-spacing: 0.5px;">Republic of the Philippines</div>
                    <div style="font-size: 13.5px; font-weight: bold; color: #1e3a8a; text-transform: uppercase; letter-spacing: 0.5px; margin: 1.5px 0;">DEPARTMENT OF LABOR AND EMPLOYMENT</div>
                    <div style="font-size: 10px; font-weight: bold; color: #334155; margin-bottom: 1.5px;">Regional Office No. X — Bukidnon Field Office</div>
                    <div style="font-size: 7.5px; color: #64748b;">DOLE-CARE: Comprehensive Assistance and Resource Eligibility System — Official Masterlist (Alphabetical Order)</div>
                </td>
            </tr>
        </table>
        <div style="margin-top: 4px; font-size: 7px; color: #64748b;">
            Generated on: <strong>{{ date('F d, Y h:i A') }}</strong> &nbsp;&bull;&nbsp;
            Total Beneficiaries Shown: <strong>{{ $beneficiaries->count() }}</strong>
            @if(!empty($isTruncated))
                of <strong>{{ number_format($totalFilteredCount ?? $beneficiaries->count()) }}</strong>
            @endif
            &nbsp;&bull;&nbsp;
            <span>Official DOLE Bukidnon Field Office Masterlist</span>
        </div>
    </div>

    @if(!empty($isTruncated))
        <div style="margin-bottom: 6px; padding: 5px 8px; background-color: #fffbeb; border: 1px solid #f59e0b; color: #92400e; font-size: 7.5px; font-weight: bold;">
            NOTICE: PDF reports are limited to the first {{ $pdfLimit ?? 250 }} matching records for print performance ({{ number_format($totalFilteredCount) }} total matched). Please export to Excel (.xlsx) or CSV for the complete masterlist.
        </div>
    @endif

    @if(!empty($maskPii))
        <div style="margin-bottom: 6px; padding: 4px 8px; background-color: #eff6ff; border: 1px solid #93c5fd; color: #1e3a8a; font-size: 7.5px; font-weight: bold;">
            DATA PRIVACY NOTICE (RA 10173): Viewer export copy — Government ID and Contact Numbers are partially masked.
        </div>
    @endif

    <table>
        <thead>
            <tr>
                <th style="width: 3%; text-align: center;">#</th>
                <th style="width: 13%;">Full Name</th>
                <th style="width: 8%; text-align: center;">Date of Birth</th>
                <th style="width: 4%; text-align: center;">Age</th>
                <th style="width: 5%; text-align: center;">Sex</th>
                <th style="width: 9%;">Municipality</th>
                <th style="width: 9%;">Barangay</th>
                <th style="width: 10%;">House Number / Address</th>
                <th style="width: 9%;">Gov ID Number</th>
                <th style="width: 8%;">Contact Number</th>
                <th style="width: 15%;">Year - Project Name</th>
                <th style="width: 7%; text-align: center;">Risk Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach($beneficiaries as $index => $b)
                @php
                    $maxScore = $b->duplicateFlags->max('match_score') ?? 0;
                    if ($maxScore >= 100) {
                        $riskLabel = 'Exact (100%)';
                        $riskClass = 'risk-exact';
                    } elseif ($maxScore >= 85) {
                        $riskLabel = "High ({$maxScore}%)";
                        $riskClass = 'risk-high';
                    } elseif ($maxScore >= 70) {
                        $riskLabel = "Mod ({$maxScore}%)";
                        $riskClass = 'risk-mod';
                    } elseif ($maxScore > 0) {
                        $riskLabel = "Low ({$maxScore}%)";
                        $riskClass = 'risk-clean';
                    } else {
                        $riskLabel = 'Clean (0%)';
                        $riskClass = 'risk-clean';
                    }
                @endphp
                <tr>
                    <td style="text-align: center;">{{ $index + 1 }}</td>
                    <td><strong>{{ $b->full_name }}</strong></td>
                    <td style="text-align: center;">{{ $b->date_of_birth ? $b->date_of_birth->format('M d, Y') : '—' }}</td>
                    <td style="text-align: center;">{{ $b->age }}</td>
                    <td style="text-align: center;">{{ $b->sex }}</td>
                    <td>{{ $b->municipality }}</td>
                    <td>{{ $b->barangay }}</td>
                    <td>{{ $b->address ?: '—' }}</td>
                    <td>{{ !empty($maskPii) ? \App\Http\Controllers\ExportController::maskSensitiveValue($b->government_id_number, '—') : ($b->government_id_number ?: '—') }}</td>
                    <td>{{ !empty($maskPii) ? \App\Http\Controllers\ExportController::maskSensitiveValue($b->contact_number, '—') : ($b->contact_number ?: '—') }}</td>
                    <td>
                        @php
                            $yearProjectLabel = \App\Exports\BeneficiariesExport::formatYearProjectLabel($b, false);
                        @endphp
                        @if($yearProjectLabel !== 'N/A')
                            <span class="badge">{{ $yearProjectLabel }}</span>
                        @else
                            —
                        @endif
                    </td>
                    <td style="text-align: center;" class="{{ $riskClass }}">{{ $riskLabel }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="footer">
        DOLE-CARE | DOLE Bukidnon Field Office — Comprehensive Assistance and Resource Eligibility System | Page 1
    </div>
</body>
</html>
