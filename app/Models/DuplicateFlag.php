<?php

namespace App\Models;

use App\Services\DuplicateDetectionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DuplicateFlag extends Model
{
    /**
     * @var list<string>
     */
    protected $appends = [
        'score_breakdown_full',
    ];

    protected $fillable = [
        'beneficiary_id',
        'matched_beneficiary_id',
        'match_score',
        'match_type',
        'matched_fields',
        'household_match_flag',
        'status',
        'reviewed_by',
        'remarks',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'matched_fields' => 'array',
            'match_score' => 'integer',
            'household_match_flag' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Beneficiary, $this>
     */
    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class);
    }

    /**
     * @return BelongsTo<Beneficiary, $this>
     */
    public function matchedBeneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class, 'matched_beneficiary_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Scope to duplicate flags tied to active (non-deleted) beneficiaries.
     * Preserves validator-rejected (`resolved_duplicate`) records as long as
     * the matched master beneficiary is still active.
     *
     * @param  Builder<DuplicateFlag>  $query
     */
    public function scopeActiveRecords(Builder $query): void
    {
        $statusColumn = $this->qualifyColumn('status');

        $query->where(function (Builder $activeQuery) use ($statusColumn): void {
            $activeQuery->where(function (Builder $standard) use ($statusColumn): void {
                $standard->where($statusColumn, '!=', 'resolved_duplicate')
                    ->whereHas('beneficiary')
                    ->whereHas('matchedBeneficiary');
            })->orWhere(function (Builder $removed) use ($statusColumn): void {
                $removed->where($statusColumn, 'resolved_duplicate')
                    ->whereHas('matchedBeneficiary');
            });
        });
    }

    /**
     * Dynamically compute the household address comparison string using live beneficiary data.
     */
    public function getHouseholdAddressDetail(): string
    {
        $newAddr = trim($this->beneficiary?->address ?? '');
        $existAddr = trim($this->matchedBeneficiary?->address ?? '');

        if (! empty($newAddr) && ! empty($existAddr) && mb_strtolower($newAddr) === mb_strtolower($existAddr)) {
            return "SAME ADDRESS: Both records list identical address \"{$newAddr}\" — likely SAME house number / family unit.";
        }

        if (empty($newAddr) && empty($existAddr)) {
            return 'No Sitio/House Address specified on both records — Reviewer must confirm if applicants live in separate physical houses.';
        }

        if (empty($newAddr) || empty($existAddr)) {
            $newDisplay = ! empty($newAddr) ? $newAddr : '(not specified)';
            $existDisplay = ! empty($existAddr) ? $existAddr : '(not specified)';

            return "Incomplete address details: New=\"{$newDisplay}\" vs Existing=\"{$existDisplay}\" — Sitio/House No. needed to confirm separate house numbers.";
        }

        return "Different addresses detected: New=\"{$newAddr}\" vs Existing=\"{$existAddr}\" — verify if truly separate house numbers.";
    }

    /**
     * Return the full 6-area weighted score breakdown for display & auditing.
     *
     * @return array<string, array{key: string, label: string, points: int, max: int, matched: bool, reason: string}>
     */
    public function getScoreBreakdownFullAttribute(): array
    {
        return $this->getScoreBreakdown();
    }

    /**
     * Resolve the per-area scoring breakdown (Core 80 pts: Last Name 20, Middle Name 20,
     * Birthdate 20, Gov ID 20; Supporting 20 pts: First Name 10, Address 10).
     * Clearly distinguishes "Not Provided" from "Different" for zero-point areas.
     *
     * @return array<string, array{key: string, label: string, group: string, points: int, max: int, matched: bool, status: string, reason: string}>
     */
    public function getScoreBreakdown(): array
    {
        $stored = $this->matched_fields['score_breakdown'] ?? null;

        if (! is_array($stored) && $this->beneficiary && $this->matchedBeneficiary) {
            $computed = app(DuplicateDetectionService::class)->checkDuplicates([
                'first_name' => $this->beneficiary->first_name,
                'middle_name' => $this->beneficiary->middle_name,
                'last_name' => $this->beneficiary->last_name,
                'extension_name' => $this->beneficiary->suffix,
                'date_of_birth' => $this->beneficiary->date_of_birth?->format('Y-m-d'),
                'municipality' => $this->beneficiary->municipality,
                'barangay' => $this->beneficiary->barangay,
                'address' => $this->beneficiary->address,
                'government_id_number' => $this->beneficiary->government_id_number,
            ], null, collect([$this->matchedBeneficiary]));

            $stored = $computed['flags'][0]['score_breakdown'] ?? [];
        }

        if (! is_array($stored)) {
            $stored = [];
        }

        $b1 = $this->beneficiary;
        $b2 = $this->matchedBeneficiary;

        $fieldPresence = [
            'last_name' => [trim((string) ($b1?->last_name ?? '')), trim((string) ($b2?->last_name ?? ''))],
            'middle_name' => [trim((string) ($b1?->middle_name ?? '')), trim((string) ($b2?->middle_name ?? ''))],
            'dob' => [
                $b1?->date_of_birth?->format('Y-m-d') ?? (string) ($this->matched_fields['rejected_applicant_dob'] ?? ''),
                $b2?->date_of_birth?->format('Y-m-d') ?? '',
            ],
            'gov_id' => [
                DuplicateDetectionService::normalizeGovId($b1?->government_id_number ?? ($this->matched_fields['rejected_applicant_gov_id'] ?? null)) ?? '',
                DuplicateDetectionService::normalizeGovId($b2?->government_id_number) ?? '',
            ],
            'first_name' => [trim((string) ($b1?->first_name ?? '')), trim((string) ($b2?->first_name ?? ''))],
            'address' => [
                trim((string) ($b1?->barangay ?? $b1?->municipality ?? ($this->matched_fields['rejected_applicant_address'] ?? ''))),
                trim((string) ($b2?->barangay ?? $b2?->municipality ?? '')),
            ],
        ];

        $result = [];
        foreach (DuplicateDetectionService::SCORING_WEIGHTS as $key => $meta) {
            $entry = $stored[$key] ?? null;
            $points = is_array($entry) ? (int) ($entry['points'] ?? 0) : 0;

            if ($points >= $meta['max']) {
                $status = 'exact';
                $reason = is_array($entry) && ! empty($entry['reason']) ? (string) $entry['reason'] : 'Exact match';
            } elseif ($points > 0) {
                $status = 'partial';
                $reason = is_array($entry) && ! empty($entry['reason']) ? (string) $entry['reason'] : 'Partial / Typo match (Half)';
            } else {
                [$val1, $val2] = $fieldPresence[$key] ?? ['', ''];
                if ($val1 === '' || $val2 === '') {
                    $status = 'missing';
                    $reason = 'Not Provided';
                } else {
                    $status = 'different';
                    $reason = 'Different';
                }
            }

            $result[$key] = [
                'key' => $key,
                'label' => $meta['label'],
                'group' => $meta['group'],
                'points' => $points,
                'max' => $meta['max'],
                'matched' => $points > 0,
                'status' => $status,
                'reason' => $reason,
            ];
        }

        return $result;
    }

    /**
     * Count how many of the 4 core identity fields (Last Name, Middle Name, Birthdate, Gov ID) matched.
     */
    public function getCoreFieldsMatchedCount(): int
    {
        return collect($this->getScoreBreakdown())
            ->filter(fn (array $area): bool => $area['group'] === 'core' && $area['matched'])
            ->count();
    }

    /**
     * Build structured, color-coded Policy & Verification Alerts (or Household Insights)
     * displayed right below the Scoring Breakdown by Field Area card.
     *
     * @param  array<string, array{key: string, label: string, group: string, points: int, max: int, matched: bool, status: string, reason: string}>|null  $scoreBreakdown
     * @return list<array{tone: string, icon: string, text: string}>
     */
    public function getVerificationAlerts(?array $scoreBreakdown = null): array
    {
        $mf = is_array($this->matched_fields) ? $this->matched_fields : [];
        $alerts = [];

        if ($this->household_match_flag) {
            if (! empty($mf['household_surname']) && is_string($mf['household_surname'])) {
                $alerts[] = ['tone' => 'indigo', 'icon' => 'users', 'text' => $mf['household_surname']];
            }
            if (! empty($mf['household_program']) && is_string($mf['household_program'])) {
                $alerts[] = ['tone' => 'amber', 'icon' => 'calendar', 'text' => $mf['household_program']];
            }
            if (! empty($mf['household_address'])) {
                $alerts[] = ['tone' => 'blue', 'icon' => 'map_pin', 'text' => $this->getHouseholdAddressDetail()];
            }
            if (! empty($mf['household_action']) && is_string($mf['household_action'])) {
                $alerts[] = ['tone' => 'rose', 'icon' => 'shield', 'text' => $mf['household_action']];
            }

            if (! empty($mf['cross_program']) && is_string($mf['cross_program'])) {
                foreach (explode(' | ', $mf['cross_program']) as $conflict) {
                    if (trim($conflict) !== '') {
                        $alerts[] = ['tone' => 'red', 'icon' => 'alert', 'text' => trim($conflict)];
                    }
                }
            }

            if (! empty($mf['same_program']) && is_string($mf['same_program'])) {
                $alerts[] = ['tone' => 'amber', 'icon' => 'calendar', 'text' => $mf['same_program']];
            }

            return $alerts;
        }

        $breakdown = $scoreBreakdown ?? $this->getScoreBreakdown();
        $coreMatchedLabels = [];
        $coreUnmatchedLabels = [];
        foreach ($breakdown as $area) {
            if (($area['group'] ?? '') !== 'core') {
                continue;
            }
            if ($area['matched']) {
                $coreMatchedLabels[] = $area['label'];
            } else {
                $coreUnmatchedLabels[] = $area['label'];
            }
        }

        $coreCount = count($coreMatchedLabels);
        $b1 = $this->beneficiary;
        $b2 = $this->matchedBeneficiary;

        // 1. Indigo Banner: Identity Overlap / Special Name Note
        $specialIdentityNotes = [];
        foreach (['suffix_mismatch', 'middle_name_discrepancy', 'transposed_name', 'compound_surname'] as $specialKey) {
            if (! empty($mf[$specialKey]) && is_string($mf[$specialKey])) {
                $specialIdentityNotes[] = $mf[$specialKey];
            }
        }

        if (! empty($specialIdentityNotes)) {
            foreach ($specialIdentityNotes as $note) {
                $alerts[] = ['tone' => 'indigo', 'icon' => 'users', 'text' => $note];
            }
        } else {
            $matchedCoreList = ! empty($coreMatchedLabels) ? implode(', ', $coreMatchedLabels) : 'None';
            $summaryText = "Core Identity Overlap ({$coreCount}/4): {$matchedCoreList} matched";
            if (! empty($coreUnmatchedLabels)) {
                $summaryText .= ' — '.implode(' & ', $coreUnmatchedLabels).' did not match.';
            } else {
                $summaryText .= ' across all 4 core identity fields.';
            }
            $alerts[] = ['tone' => 'indigo', 'icon' => 'users', 'text' => $summaryText];
        }

        // 2. Red / Amber Banners: Program & Cycle Rules
        if (! empty($mf['cross_program']) && is_string($mf['cross_program'])) {
            foreach (explode(' | ', $mf['cross_program']) as $conflict) {
                if (trim($conflict) !== '') {
                    $alerts[] = ['tone' => 'red', 'icon' => 'alert', 'text' => trim($conflict)];
                }
            }
        }

        if (! empty($mf['same_program']) && is_string($mf['same_program'])) {
            $alerts[] = ['tone' => 'amber', 'icon' => 'calendar', 'text' => $mf['same_program']];
        } elseif ($b1 && $b2 && $b1->relationLoaded('beneficiaryPrograms') && $b2->relationLoaded('beneficiaryPrograms')) {
            $b1Keys = $b1->beneficiaryPrograms
                ->map(fn (BeneficiaryProgram $bp): ?string => $bp->program?->code ? $bp->program->code.'|'.$bp->availment_year : null)
                ->filter()
                ->unique();
            $sharedProgram = $b2->beneficiaryPrograms
                ->first(fn (BeneficiaryProgram $bp): bool => $bp->program?->code && $b1Keys->contains($bp->program->code.'|'.$bp->availment_year));

            if ($sharedProgram) {
                $code = $sharedProgram->program->code;
                $year = $sharedProgram->availment_year;
                $alerts[] = [
                    'tone' => 'amber',
                    'icon' => 'calendar',
                    'text' => "Both enrolled in {$code} for calendar year {$year} — verify against program availment limits.",
                ];
            }
        }

        // 3. Blue Banner: Residency / Birthdate / Gov ID Verification Cue
        if (! empty($mf['purok_insight']) && is_string($mf['purok_insight'])) {
            $alerts[] = ['tone' => 'blue', 'icon' => 'map_pin', 'text' => $mf['purok_insight']];
        } else {
            $verificationDetails = [];
            $govArea = $breakdown['gov_id'] ?? null;
            $dobArea = $breakdown['dob'] ?? null;

            if ($govArea && $govArea['matched']) {
                $verificationDetails[] = 'Matching Government ID detected (strong indicator of same individual)';
            } elseif ($govArea && $govArea['status'] === 'different') {
                $verificationDetails[] = 'Different Government IDs recorded';
            } elseif ($govArea && $govArea['status'] === 'missing') {
                $verificationDetails[] = 'Government ID missing on at least one record';
            }

            if ($dobArea && $dobArea['status'] === 'different' && $b1?->date_of_birth && $b2?->date_of_birth) {
                $verificationDetails[] = 'Different Birthdates ('.$b1->date_of_birth->format('M d, Y').' vs '.$b2->date_of_birth->format('M d, Y').')';
            } elseif ($dobArea && $dobArea['status'] === 'partial') {
                $verificationDetails[] = 'Near/typo Birthdate detected — verify against original ID or birth certificate';
            }

            $brgy1 = trim((string) ($b1?->barangay ?? ''));
            $brgy2 = trim((string) ($b2?->barangay ?? ''));
            if ($brgy1 !== '' && $brgy2 !== '') {
                if (mb_strtolower($brgy1) === mb_strtolower($brgy2)) {
                    $verificationDetails[] = "Same Barangay ({$brgy1})";
                } else {
                    $verificationDetails[] = "Different Barangays ({$brgy1} vs {$brgy2})";
                }
            }

            if (! empty($verificationDetails)) {
                $alerts[] = [
                    'tone' => 'blue',
                    'icon' => 'map_pin',
                    'text' => implode(' · ', $verificationDetails).'.',
                ];
            }
        }

        // 4. Rose Banner: Recommended Reviewer Action based on 4-Tier Risk Scale
        $score = (int) $this->match_score;
        if ($score >= DuplicateDetectionService::BAND_EXACT_MIN) {
            $actionText = 'DUPLICATE ACTION NEEDED: All 6 identity fields match 100%. Reject & archive the duplicate entry unless officially documented as an exception.';
        } elseif ($score >= DuplicateDetectionService::BAND_HIGH_MIN) {
            $actionText = 'VERIFICATION NEEDED: High probability of duplicate entry (minor typo or missing field). Confirm original Government ID and Birthdate before deciding.';
        } elseif ($score >= DuplicateDetectionService::BAND_POSSIBLE_MIN) {
            $actionText = 'IDENTITY VERIFICATION NEEDED: Confirm whether records belong to the same individual or relatives (verify original Government ID, Birthdate, and Barangay residency).';
        } else {
            $actionText = 'REVIEW RECOMMENDED: Partial name or detail overlap detected. Confirm distinct identity before approving as Not a Duplicate.';
        }

        $alerts[] = ['tone' => 'rose', 'icon' => 'shield', 'text' => $actionText];

        return $alerts;
    }
}
