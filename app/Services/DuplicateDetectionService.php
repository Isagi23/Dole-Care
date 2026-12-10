<?php

namespace App\Services;

use App\Models\Beneficiary;
use App\Models\BeneficiaryProgram;
use App\Models\DuplicateFlag;
use App\Models\SystemSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class DuplicateDetectionService
{
    /**
     * Cross-program conflict matrix.
     * Key = program being applied for, Value = array of programs that conflict with it.
     *
     * @var array<string, array<string>>
     */
    private const CROSS_PROGRAM_CONFLICTS = [
        'TUPAD' => ['SPES', 'GIP', 'DILP'],
        'SPES' => ['TUPAD', 'GIP'],
        'GIP' => ['TUPAD', 'SPES'],
        'DILP' => ['TUPAD'],
    ];

    /**
     * Check a proposed beneficiary payload against existing records in the database.
     * Detects both identity duplicates AND cross-program eligibility conflicts.
     *
     * @param  array  $data  Beneficiary input data (must include 'program_code' and 'availment_year' for cross-program checks)
     * @param  int|null  $excludeId  ID of beneficiary to exclude (for update checks)
     * @param  Collection<int, Beneficiary>|null  $candidates  Pre-loaded candidate set (with beneficiaryPrograms.program).
     *                                                         Pass this to avoid re-querying every existing beneficiary on
     *                                                         each call — e.g. a batched import scan.
     * @return array{has_duplicates: bool, flags: array, is_exact: bool, max_score: int, cross_program_conflicts: array}
     */
    public function checkDuplicates(array $data, ?int $excludeId = null, ?Collection $candidates = null): array
    {
        if ($candidates === null) {
            $query = Beneficiary::with(['beneficiaryPrograms.program']);
            if ($excludeId) {
                $query->where('id', '!=', $excludeId);
            }

            $candidates = $query->get();
        } elseif ($excludeId) {
            $candidates = $candidates->where('id', '!=', $excludeId)->values();
        }
        $matches = [];
        $maxScore = 0;
        $hasExact = false;
        $crossProgramConflicts = [];

        $rawInputLastName = (string) ($data['last_name'] ?? '');
        $rawInputFirstName = (string) ($data['first_name'] ?? '');
        $rawInputMiddleName = (string) ($data['middle_name'] ?? '');

        $inputLastName = self::normalizeNameString($rawInputLastName);
        $inputFirstName = self::normalizeNameString($rawInputFirstName);
        $inputMiddleName = self::normalizeNameString($rawInputMiddleName);

        $cleanInputLast = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($inputLastName)));
        $cleanInputFirst = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($inputFirstName)));

        $inputDob = isset($data['date_of_birth']) ? date('Y-m-d', strtotime($data['date_of_birth'])) : null;
        $inputGovId = ! empty($data['government_id_number']) ? preg_replace('/[^a-zA-Z0-9]/', '', $data['government_id_number']) : null;
        $inputContact = ! empty($data['contact_number']) ? preg_replace('/[^0-9]/', '', $data['contact_number']) : null;
        $inputMuni = mb_strtolower(trim($data['municipality'] ?? ''));
        $inputBrgy = mb_strtolower(trim($data['barangay'] ?? ''));

        $inputProgramCode = strtoupper($data['program_code'] ?? '');
        $inputYear = (int) ($data['availment_year'] ?? date('Y'));

        $threshold = (int) SystemSetting::get('duplicate_threshold', 70);
        $enableDobCheck = SystemSetting::get('enable_exact_dob_check', '1') === '1';
        $enableGovIdCheck = SystemSetting::get('enable_gov_id_check', '1') === '1';

        [$inputBaseFirst, $inputBaseLast, $inputSuffix] = self::extractBaseNameAndSuffix($inputFirstName, $inputLastName, (string) ($data['extension_name'] ?? ''));

        foreach ($candidates as $candidate) {
            $score = 0;
            $matchedFields = [];

            // 1. Name Match (Up to 40 pts)
            $candLastName = self::normalizeNameString($candidate->last_name ?? '');
            $candFirstName = self::normalizeNameString($candidate->first_name ?? '');
            $candMiddleName = self::normalizeNameString($candidate->middle_name ?? '');

            $cleanCandLast = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($candLastName)));
            $cleanCandFirst = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($candFirstName)));

            [$candBaseFirst, $candBaseLast, $candSuffix] = self::extractBaseNameAndSuffix($candFirstName, $candLastName);

            $isExactNameMatch = false;
            $hasSuffixMismatch = false;
            $isTransposedNameMatch = false;
            $isCompoundSurnameMatch = false;
            $nameScore = 0;

            if (
                (! empty($inputLastName) && ! empty($candLastName) && $inputLastName === $candLastName && ! empty($inputFirstName) && ! empty($candFirstName) && $inputFirstName === $candFirstName) ||
                (! empty($cleanInputLast) && ! empty($cleanCandLast) && $cleanInputLast === $cleanCandLast && ! empty($cleanInputFirst) && ! empty($cleanCandFirst) && $cleanInputFirst === $cleanCandFirst)
            ) {
                if ($inputSuffix !== $candSuffix) {
                    $hasSuffixMismatch = true;
                    $nameScore = 36;
                    $matchedFields['name'] = 'Same Name with Missing/Different Suffix (Jr./Sr./III) (36 pts)';
                } else {
                    $isExactNameMatch = true;
                    $nameScore = 40;
                    $matchedFields['name'] = 'Exact name match (40 pts)';
                }
            } elseif (
                ! empty($inputBaseFirst) && ! empty($candBaseFirst) && $inputBaseFirst === $candBaseFirst &&
                ! empty($inputBaseLast) && ! empty($candBaseLast) && $inputBaseLast === $candBaseLast &&
                $inputSuffix !== $candSuffix
            ) {
                $hasSuffixMismatch = true;
                $nameScore = 36;
                $matchedFields['name'] = 'Same Name with Missing/Different Suffix (Jr./Sr./III) (36 pts)';
            } elseif (
                // Transposed First & Last Names (e.g., Cruz, Juan vs Juan, Cruz or Cruz, Juan Dela vs Juan, Cruz Dela)
                ((! empty($cleanInputLast) && ! empty($cleanCandFirst) && $cleanInputLast === $cleanCandFirst) &&
                 (! empty($cleanInputFirst) && ! empty($cleanCandLast) && $cleanInputFirst === $cleanCandLast))
                ||
                ((! empty($cleanInputLast) && ! empty($candFirstName) && (explode(' ', $candFirstName)[0] === $inputLastName || str_contains($candFirstName, $inputLastName))) &&
                 (! empty($cleanCandLast) && ! empty($inputFirstName) && (explode(' ', $inputFirstName)[0] === $candLastName || str_contains($inputFirstName, $candLastName))))
            ) {
                $isTransposedNameMatch = true;
                $nameScore = 38;
                $matchedFields['name'] = 'Transposed name match (Swapped First and Last Name) (38 pts)';
            } else {
                // Check for Compound / Maiden Name Variation (e.g., Santos vs Santos-Cruz, Santos Cruz, Cruz-Santos)
                $inputLastTokens = preg_split('/[\s\-]+/', $inputLastName, -1, PREG_SPLIT_NO_EMPTY);
                $candLastTokens = preg_split('/[\s\-]+/', $candLastName, -1, PREG_SPLIT_NO_EMPTY);

                $hasCompoundMatch = false;
                if ($inputFirstName === $candFirstName || $cleanInputFirst === $cleanCandFirst) {
                    if (
                        (! empty($cleanInputLast) && ! empty($cleanCandLast) && (str_contains($cleanInputLast, $cleanCandLast) || str_contains($cleanCandLast, $cleanInputLast))) ||
                        ! empty(array_intersect($inputLastTokens, $candLastTokens))
                    ) {
                        $hasCompoundMatch = true;
                    }
                }

                if ($hasCompoundMatch) {
                    $isCompoundSurnameMatch = true;
                    $nameScore = 35;
                    $matchedFields['name'] = 'Compound / Maiden name variation match (e.g. Santos vs Santos-Cruz) (35 pts)';
                } else {
                    // Enhanced Phonetic (Metaphone/Soundex) & Levenshtein matching for misspelled names
                    $lastLev = (! empty($cleanInputLast) && ! empty($cleanCandLast)) ? levenshtein($cleanInputLast, $cleanCandLast) : 99;
                    $lastMetaMatch = (! empty($cleanInputLast) && ! empty($cleanCandLast)) &&
                        (metaphone($cleanInputLast) === metaphone($cleanCandLast) || soundex($cleanInputLast) === soundex($cleanCandLast));

                    $firstTokensInput = array_values(array_filter(preg_split('/\s+/', $inputFirstName, -1, PREG_SPLIT_NO_EMPTY)));
                    $firstTokensCand = array_values(array_filter(preg_split('/\s+/', $candFirstName, -1, PREG_SPLIT_NO_EMPTY)));

                    $primaryInputToken = $firstTokensInput[0] ?? '';
                    $primaryCandToken = $firstTokensCand[0] ?? '';

                    $cleanPrimaryIn = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($primaryInputToken)));
                    $cleanPrimaryCand = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($primaryCandToken)));

                    $isPrimaryTokenMatch = false;
                    if (! empty($cleanPrimaryIn) && ! empty($cleanCandFirst)) {
                        if (soundex($cleanPrimaryIn) === soundex($cleanCandFirst) || levenshtein($cleanPrimaryIn, $cleanCandFirst) <= 2) {
                            $isPrimaryTokenMatch = true;
                        }
                    }

                    if (! empty($cleanPrimaryCand) && ! empty($cleanInputFirst)) {
                        if (soundex($cleanPrimaryCand) === soundex($cleanInputFirst) || levenshtein($cleanPrimaryCand, $cleanInputFirst) <= 2) {
                            $isPrimaryTokenMatch = true;
                        }
                    }

                    if (! empty($cleanPrimaryIn) && ! empty($cleanPrimaryCand)) {
                        if (soundex($cleanPrimaryIn) === soundex($cleanPrimaryCand) || levenshtein($cleanPrimaryIn, $cleanPrimaryCand) <= 2) {
                            $isPrimaryTokenMatch = true;
                        }
                    }

                    if (! $isPrimaryTokenMatch) {
                        foreach ($firstTokensInput as $tIn) {
                            $cIn = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($tIn)));
                            if (empty($cIn)) {
                                continue;
                            }
                            foreach ($firstTokensCand as $tCand) {
                                $cCand = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($tCand)));
                                if (empty($cCand)) {
                                    continue;
                                }
                                if (soundex($cIn) === soundex($cCand) || levenshtein($cIn, $cCand) <= 2) {
                                    $isPrimaryTokenMatch = true;
                                    break 2;
                                }
                            }
                        }
                    }

                    similar_text($cleanInputLast.' '.$cleanInputFirst, $cleanCandLast.' '.$cleanCandFirst, $percent);

                    if (($lastLev <= 2 || $lastMetaMatch) && ($isPrimaryTokenMatch)) {
                        $nameScore = 35;
                        $matchedFields['name'] = 'Phonetic & First Name Token similarity match (35 pts)';
                    } elseif ($isPrimaryTokenMatch) {
                        $nameScore = 35;
                        $matchedFields['name'] = 'Primary first name token match (Soundex / Levenshtein <= 2) (35 pts)';
                    } elseif ($percent >= 70) {
                        $nameScore = round(($percent / 100) * 40);
                        $matchedFields['name'] = sprintf('Fuzzy name match (%.0f%% similarity, %d pts)', $percent, $nameScore);
                    }
                }
            }
            $score += $nameScore;

            // 1b. Middle Name Match (Up to 10 pts)
            $candMiddleName = mb_strtolower(trim($candidate->middle_name ?? ''));
            $cleanInputMiddle = preg_replace('/[^a-z0-9]/', '', $inputMiddleName);
            $cleanCandMiddle = preg_replace('/[^a-z0-9]/', '', $candMiddleName);
            $hasDifferentMiddleName = false;

            if (! empty($cleanInputMiddle) && ! empty($cleanCandMiddle)) {
                if ($cleanInputMiddle === $cleanCandMiddle) {
                    $score += 10;
                    $matchedFields['middle_name'] = 'Exact Middle Name match (10 pts)';
                } elseif (
                    soundex($cleanInputMiddle) === soundex($cleanCandMiddle) ||
                    levenshtein($cleanInputMiddle, $cleanCandMiddle) <= 1
                ) {
                    $score += 8;
                    $matchedFields['middle_name'] = 'Fuzzy Middle Name match (8 pts)';
                } else {
                    $hasDifferentMiddleName = true;
                    $matchedFields['middle_name_discrepancy'] = sprintf(
                        'Same Name with Different Middle Name ("%s" vs "%s")',
                        $candidate->middle_name ?? 'N/A',
                        $data['middle_name'] ?? 'N/A'
                    );
                }
            }

            // 2. Date of Birth Match (Up to 30 pts)
            $candDob = $candidate->date_of_birth ? $candidate->date_of_birth->format('Y-m-d') : null;
            $isSameDob = ($enableDobCheck && $inputDob && $candDob && $inputDob === $candDob);

            if ($enableDobCheck && $inputDob && $candDob) {
                if ($isSameDob) {
                    $score += 30;
                    $matchedFields['dob'] = 'Same Date of Birth (30 pts)';
                } elseif (
                    date('Y', strtotime($inputDob)) === date('Y', strtotime($candDob)) &&
                    date('m-d', strtotime($inputDob)) === date('d-m', strtotime($candDob))
                ) {
                    $score += 24;
                    $matchedFields['dob'] = 'Inverted Month-Day Date of Birth (24 pts)';
                } elseif (
                    levenshtein($inputDob, $candDob) === 1 &&
                    (date('Y-m', strtotime($inputDob)) !== date('Y-m', strtotime($candDob)) ||
                     abs((int) date('d', strtotime($inputDob)) - (int) date('d', strtotime($candDob))) === 1)
                ) {
                    $score += 22;
                    $matchedFields['dob'] = 'Near Date of Birth Match (Single-digit typo detected) (22 pts)';
                } elseif (
                    date('Y-m', strtotime($inputDob)) === date('Y-m', strtotime($candDob)) &&
                    abs((int) date('d', strtotime($inputDob)) - (int) date('d', strtotime($candDob))) <= 3
                ) {
                    $dayDiff = abs((int) date('d', strtotime($inputDob)) - (int) date('d', strtotime($candDob)));
                    $score += 20;
                    $matchedFields['dob'] = sprintf('Near Birthdate Match (Day differs by %d day(s)) (20 pts)', $dayDiff);
                } elseif (levenshtein($inputDob, $candDob) === 1) {
                    $score += 22;
                    $matchedFields['dob'] = 'Near Date of Birth Match (Single-digit typo detected) (22 pts)';
                }
            }

            // 3. Government ID Check (35 pts)
            $candGovId = ! empty($candidate->government_id_number) ? preg_replace('/[^a-zA-Z0-9]/', '', $candidate->government_id_number) : null;
            $isSameGovId = ($enableGovIdCheck && $inputGovId && $candGovId && $inputGovId === $candGovId);
            if ($isSameGovId) {
                $score += 35;
                $matchedFields['gov_id'] = 'Same Government ID Number (35 pts)';
            }

            // 4. Address Match (15 pts)
            $candMuni = mb_strtolower(trim($candidate->municipality ?? ''));
            $candBrgy = mb_strtolower(trim($candidate->barangay ?? ''));
            $isSameMuni = ($inputMuni && $candMuni && $inputMuni === $candMuni);
            $isSameAddress = ($isSameMuni && $inputBrgy && $candBrgy && $inputBrgy === $candBrgy);
            if ($isSameAddress) {
                $score += 15;
                $matchedFields['address'] = 'Same Municipality & Barangay (15 pts)';
            } elseif ($isSameMuni) {
                $score += 10;
                $matchedFields['address'] = 'Same Municipality ('.($candidate->municipality ?? '').') (10 pts)';
            }

            // 5. Contact Match (15 pts)
            $candContact = ! empty($candidate->contact_number) ? preg_replace('/[^0-9]/', '', $candidate->contact_number) : null;
            $isSameContact = ($inputContact && $candContact && $inputContact === $candContact);
            if ($isSameContact) {
                $score += 15;
                $matchedFields['contact'] = 'Same Contact Number (15 pts)';
            }

            // 6. Name-First Priority & Permutation Override Rules
            // Exact Name Rule:
            $isSameNameDifferentIdentity = false;
            if ($isExactNameMatch) {
                if ($score < 75) {
                    $score = 75;
                }
                $isSameNameDifferentIdentity = (! $isSameDob || ! $isSameGovId);
                $matchedFields['same_name_alert'] = sprintf(
                    'Exact Name Match: Identical candidate name detected ("%s, %s" vs "%s, %s") (Existing DOB: %s vs Entered: %s)',
                    $candidate->last_name,
                    $candidate->first_name,
                    $data['last_name'] ?? '',
                    $data['first_name'] ?? '',
                    $candDob ?? 'N/A',
                    $inputDob ?? 'N/A'
                );
            }

            // Transposed Name Rule (Swapped First and Last Names with matching DOB):
            if ($isTransposedNameMatch && $isSameDob) {
                if ($score < 75) {
                    $score = 75;
                }
                $matchedFields['transposed_alert'] = sprintf(
                    'Transposed Name Match (Swapped First and Last Name) with matching Date of Birth (%s)',
                    $candDob ?? 'N/A'
                );
            }

            // Compound / Maiden Name Rule (with matching DOB):
            if ($isCompoundSurnameMatch && $isSameDob) {
                if ($score < 75) {
                    $score = 75;
                }
                $matchedFields['compound_alert'] = sprintf(
                    'Compound / Maiden Name Match (%s vs %s) with matching Date of Birth (%s)',
                    $candidate->last_name,
                    $data['last_name'] ?? '',
                    $candDob ?? 'N/A'
                );
            }

            // Fuzzy Token & SOUNDEX First-Name Rule:
            // e.g. "Caliao, Atheo" vs "Caliao, Atheo Jessar" (same last name, matching primary first name or SOUNDEX)
            $inputFirstToken = explode(' ', $inputFirstName)[0] ?? '';
            $candFirstToken = explode(' ', $candFirstName)[0] ?? '';

            if (! $isExactNameMatch && ! empty($cleanInputLast) && $cleanInputLast === $cleanCandLast) {
                $isTokenMatch = (! empty($inputFirstToken) && ! empty($candFirstToken)) &&
                    ($inputFirstToken === $candFirstToken || str_contains($candFirstName, $inputFirstToken) || str_contains($inputFirstName, $candFirstToken));
                $isSoundexMatch = (! empty($cleanInputFirst) && ! empty($cleanCandFirst)) &&
                    (soundex($cleanInputFirst) === soundex($cleanCandFirst) ||
                     soundex($cleanPrimaryIn ?? '') === soundex($cleanPrimaryCand ?? '') ||
                     soundex($cleanPrimaryIn ?? '') === soundex($cleanCandFirst) ||
                     soundex($cleanInputFirst) === soundex($cleanPrimaryCand ?? ''));

                if ($isTokenMatch || $isSoundexMatch || $isPrimaryTokenMatch) {
                    if ($score < 75) {
                        $score = 75;
                    }
                    if (! $isSameDob || ! $isSameGovId) {
                        $isSameNameDifferentIdentity = true;
                        $matchedFields['fuzzy_token_alert'] = sprintf(
                            'Fuzzy Name / Token Variation Match ("%s, %s" vs "%s, %s")',
                            $candidate->last_name,
                            $candidate->first_name,
                            $data['last_name'] ?? '',
                            $data['first_name'] ?? ''
                        );
                    }
                }
            }

            // Location & Surname Bonus Rule:
            // If Surname + Municipality match, ensure the composite score reaches at least 75 points to trigger a DuplicateFlag record
            $isSameSurname = (! empty($cleanInputLast) && ! empty($cleanCandLast) && $cleanInputLast === $cleanCandLast);
            $isLocationSurnameMatch = false;

            if ($isSameSurname && $isSameMuni) {
                if (($nameScore >= 35 || $isPrimaryTokenMatch) && ! empty($matchedFields['dob'])) {
                    $isLocationSurnameMatch = true;
                    if ($score < 85) {
                        $score = 85;
                    }
                    $matchedFields['surname_location_bonus'] = sprintf(
                        'Location & Surname Match: Same Surname "%s", Municipality "%s", First Name Token Similarity, and Near Birthdate Typo (85 pts, HIGH RISK enforced)',
                        $candidate->last_name,
                        $candidate->municipality
                    );
                } elseif ($score >= 50 || $nameScore >= 35 || $isPrimaryTokenMatch || ! empty($matchedFields['dob'])) {
                    $isLocationSurnameMatch = true;
                    if ($score < 75) {
                        $score = 75;
                    }
                    $matchedFields['surname_location_bonus'] = sprintf(
                        'Location & Surname Match: Same Surname "%s" and Municipality "%s" (75 pts minimum enforced)',
                        $candidate->last_name,
                        $candidate->municipality
                    );
                }
            }

            // 7. Check Exact Match Criteria & DOLE Percentage Banding (100% / 85-99% / 70-84%)
            $isExactMatch = false;
            if ($isExactNameMatch && ! $hasDifferentMiddleName && ! $hasSuffixMismatch && $isSameDob && ($isSameGovId || $isSameContact || ($isSameAddress && $cleanInputMiddle === $cleanCandMiddle))) {
                $isExactMatch = true;
                $score = 100;
                $matchedFields['exact'] = 'Exact match across Name, DOB, and Address / Gov ID (100 pts)';
            } elseif ($isSameGovId && ! $hasDifferentMiddleName && ! $hasSuffixMismatch && ($isExactNameMatch || $nameScore >= 35 || $isPrimaryTokenMatch || ($cleanInputLast === $cleanCandLast && ($lastLev <= 2 || $lastMetaMatch)))) {
                // Exact Government ID match with phonetic or misspelled name
                $isExactMatch = true;
                $score = 100;
                $matchedFields['exact'] = 'Exact Government ID Match with Name / Phonetic Similarity (100 pts, EXACT MATCH)';
            }

            // Enforce DOLE 70%–84% band for missing/different suffix (Jr./Sr.) or same name with different middle name
            if (($hasSuffixMismatch || ($isExactNameMatch && $hasDifferentMiddleName)) && ! $isSameGovId) {
                $score = min(max($score, 75), 84);
                $isSameNameDifferentIdentity = true;
                if ($hasSuffixMismatch) {
                    $matchedFields['suffix_discrepancy'] = 'Missing or different suffix (Jr./Sr./III) — categorized in 70%–84% DOLE band';
                }
            }

            // Cap non-exact matches at 99% so 100% is strictly reserved for exact matches
            if (! $isExactMatch && $score >= 100) {
                $score = 99;
            }

            // Purok / Address & Sibling Comparison insight
            $rawInputAddr = trim($data['address'] ?? '');
            $rawCandAddr = trim($candidate->address ?? '');
            if ($rawInputAddr !== '' && $rawCandAddr !== '') {
                if (mb_strtolower($rawInputAddr) === mb_strtolower($rawCandAddr)) {
                    $matchedFields['purok_insight'] = "Identical Address / Purok: \"{$candidate->address}\" in {$candidate->barangay} — likely same household.";
                } else {
                    $matchedFields['purok_insight'] = "Different Address / Purok: New=\"{$rawInputAddr}\" vs Existing=\"{$rawCandAddr}\" in {$candidate->barangay} — potential siblings or relatives in separate houses.";
                }
            } elseif ($rawCandAddr !== '') {
                $matchedFields['purok_insight'] = "Existing Address: \"{$rawCandAddr}\" in {$candidate->barangay} — verify if new applicant lives in a separate home.";
            }

            if ($score > $maxScore) {
                $maxScore = $score;
            }

            $isTransposedAlert = ($isTransposedNameMatch && $isSameDob);

            if ($score >= $threshold || $isExactMatch || $isExactNameMatch || $hasSuffixMismatch || $isLocationSurnameMatch || $isTransposedAlert) {
                $matchType = 'low';
                if ($isExactMatch || $score >= 100) {
                    $matchType = 'exact';
                } elseif ($score >= 85) {
                    $matchType = 'high';
                } elseif ($score >= 70) {
                    $matchType = 'medium';
                } else {
                    $matchType = 'low';
                }

                if ($isExactMatch) {
                    $hasExact = true;
                }

                // Cross-Program Conflict Detection
                $conflicts = $this->detectCrossProgramConflicts(
                    $candidate,
                    $inputProgramCode,
                    $inputYear
                );

                if (! empty($conflicts)) {
                    $matchedFields['cross_program'] = implode(' | ', $conflicts);
                    $crossProgramConflicts[] = [
                        'beneficiary_id' => $candidate->id,
                        'beneficiary_name' => $candidate->full_name,
                        'conflicts' => $conflicts,
                    ];
                }

                // Also check same-program same-year re-enrollment
                $sameProgramSameYear = $this->detectSameProgramSameYear(
                    $candidate,
                    $inputProgramCode,
                    $inputYear
                );

                if ($sameProgramSameYear) {
                    $matchedFields['same_program'] = $sameProgramSameYear;
                }

                // Check for previous availment history and returning beneficiary status
                $latestEnrollment = $candidate->beneficiaryPrograms->sortByDesc('availment_year')->first();
                $lastAvailedInfo = null;
                if ($latestEnrollment && $latestEnrollment->program) {
                    $lastAvailedInfo = "{$latestEnrollment->program->code} {$latestEnrollment->availment_year}";
                }

                $alreadyEnrolledCurrentYear = $candidate->beneficiaryPrograms
                    ->filter(fn ($bp) => $bp->program?->code === $inputProgramCode && $bp->availment_year == $inputYear)
                    ->filter(fn ($bp) => in_array($bp->status, ['pending', 'approved']))
                    ->isNotEmpty();

                $isReturning = false;
                if (($isExactMatch || $score >= 80) && ! $alreadyEnrolledCurrentYear && $candidate->beneficiaryPrograms->isNotEmpty()) {
                    $isReturning = true;
                }

                $matchedBeneficiaryName = ! empty($candidate->full_name)
                    ? (string) $candidate->full_name
                    : trim(($candidate->last_name ?? '').', '.($candidate->first_name ?? '').' '.($candidate->middle_name ?? ''));

                $candAddress = ! empty($candidate->address) ? (string) $candidate->address : null;
                $candBarangay = ! empty($candidate->barangay) ? (string) $candidate->barangay : null;
                $candMunicipality = ! empty($candidate->municipality) ? (string) $candidate->municipality : null;

                $matches[] = [
                    'matched_beneficiary' => $candidate,
                    'matched_beneficiary_id' => (int) $candidate->id,
                    'matched_beneficiary_name' => $matchedBeneficiaryName,
                    'full_name' => $matchedBeneficiaryName,
                    'last_name' => (string) $candidate->last_name,
                    'first_name' => (string) $candidate->first_name,
                    'existing_dob' => $candDob,
                    'date_of_birth' => $candDob,
                    'existing_address' => $candAddress,
                    'address' => $candAddress,
                    'existing_barangay' => $candBarangay,
                    'barangay' => $candBarangay,
                    'existing_municipality' => $candMunicipality,
                    'municipality' => $candMunicipality,
                    'input_dob' => $inputDob,
                    'match_score' => $score,
                    'match_type' => $matchType,
                    'matched_fields' => $matchedFields,
                    'is_exact_name_match' => $isExactNameMatch,
                    'is_transposed_name_match' => $isTransposedNameMatch,
                    'is_compound_surname_match' => $isCompoundSurnameMatch,
                    'is_same_name_diff_dob' => $isExactNameMatch && ! $isSameDob,
                    'is_same_name_diff_identity' => $isSameNameDifferentIdentity,
                    'is_returning_beneficiary' => $isReturning,
                    'last_availment' => $lastAvailedInfo,
                    'latest_program_code' => $latestEnrollment?->program?->code,
                    'latest_availment_year' => $latestEnrollment?->availment_year,
                    'same_program_current_year' => $alreadyEnrolledCurrentYear,
                ];
            }
        }

        // Sort matches by score descending
        usort($matches, fn ($a, $b) => $b['match_score'] <=> $a['match_score']);

        $topMatch = $matches[0] ?? null;
        $hasReturningMatch = $topMatch['is_returning_beneficiary'] ?? false;
        $hasSameNameDiffIdentity = $topMatch['is_same_name_diff_identity'] ?? false;

        return [
            'has_duplicates' => count($matches) > 0,
            'flags' => $matches,
            'duplicates' => $matches,
            'is_exact' => $hasExact,
            'max_score' => $maxScore,
            'matched_beneficiary_name' => $topMatch ? (string) $topMatch['matched_beneficiary_name'] : null,
            'cross_program_conflicts' => $crossProgramConflicts,
            'is_returning_beneficiary' => $hasReturningMatch,
            'is_same_name_diff_identity' => $hasSameNameDiffIdentity,
            'returning_match' => $hasReturningMatch ? $topMatch : null,
            'top_match' => $topMatch,
        ];
    }

    /**
     * Detect cross-program conflicts for a matched candidate.
     * Returns human-readable conflict descriptions.
     *
     * @return array<string>
     */
    protected function detectCrossProgramConflicts(Beneficiary $candidate, string $newProgramCode, int $availmentYear): array
    {
        if (empty($newProgramCode)) {
            return [];
        }

        $conflictingPrograms = self::CROSS_PROGRAM_CONFLICTS[$newProgramCode] ?? [];
        if (empty($conflictingPrograms)) {
            return [];
        }

        $conflicts = [];
        $activeEnrollments = $candidate->beneficiaryPrograms
            ->filter(fn ($bp) => in_array($bp->status, ['pending', 'approved']))
            ->filter(fn ($bp) => $bp->availment_year == $availmentYear);

        foreach ($activeEnrollments as $enrollment) {
            $enrolledCode = $enrollment->program?->code;
            if ($enrolledCode && in_array($enrolledCode, $conflictingPrograms)) {
                $conflicts[] = "CROSS-PROGRAM CONFLICT: Already enrolled in {$enrolledCode} ({$availmentYear}) — cannot simultaneously avail {$newProgramCode}";
            }
        }

        // Same program, same year re-enrollment is handled separately
        return $conflicts;
    }

    /**
     * Detect same-program same-year re-enrollment.
     */
    protected function detectSameProgramSameYear(Beneficiary $candidate, string $programCode, int $availmentYear): ?string
    {
        if (empty($programCode)) {
            return null;
        }

        $alreadyEnrolled = $candidate->beneficiaryPrograms
            ->filter(fn ($bp) => $bp->program?->code === $programCode)
            ->filter(fn ($bp) => $bp->availment_year == $availmentYear)
            ->filter(fn ($bp) => in_array($bp->status, ['pending', 'approved']))
            ->isNotEmpty();

        if ($alreadyEnrolled) {
            $frequencyRule = in_array($programCode, ['TUPAD', 'SPES', 'DILP'])
                ? 'Maximum once per year'
                : 'Once in a lifetime';

            return "SAME PROGRAM: Already availed {$programCode} in {$availmentYear}. Rule: {$frequencyRule}.";
        }

        // GIP lifetime check
        if ($programCode === 'GIP') {
            $everEnrolled = $candidate->beneficiaryPrograms
                ->filter(fn ($bp) => $bp->program?->code === 'GIP')
                ->filter(fn ($bp) => in_array($bp->status, ['pending', 'approved']))
                ->isNotEmpty();

            if ($everEnrolled) {
                return 'GIP LIFETIME RULE: Beneficiary has already participated in GIP. This program is ONCE IN A LIFETIME only.';
            }
        }

        return null;
    }

    /**
     * Check for household-level duplicates (TUPAD only).
     *
     * Detects different individuals sharing the same surname in the same Barangay
     * who are both enrolled in TUPAD for the same calendar year. These are NOT
     * identity duplicates — they are separate people (e.g., siblings) who may or
     * may not reside in the same physical household.
     *
     * DOLE Policy: "1 beneficiary per household per calendar year" for TUPAD.
     * Individuals at different addresses (Sitio/Street/House #) are legally
     * separate households and ARE allowed to avail simultaneously.
     *
     * @param  array  $data  Beneficiary input data
     * @param  int|null  $excludeId  ID to exclude (for update checks)
     * @param  Collection<int, Beneficiary>|null  $candidates  Pre-loaded candidate set; filtered in memory instead of re-querying.
     * @return array{has_household_flags: bool, flags: array}
     */
    public function checkHouseholdDuplicates(array $data, ?int $excludeId = null, ?Collection $candidates = null): array
    {
        $programCode = strtoupper($data['program_code'] ?? '');

        // Household check only applies to TUPAD
        if ($programCode !== 'TUPAD') {
            return ['has_household_flags' => false, 'flags' => []];
        }

        $inputLastName = mb_strtolower(trim($data['last_name'] ?? ''));
        $inputFirstName = mb_strtolower(trim($data['first_name'] ?? ''));
        $inputBrgy = mb_strtolower(trim($data['barangay'] ?? ''));
        $inputAddress = mb_strtolower(trim($data['address'] ?? ''));
        $inputYear = (int) ($data['availment_year'] ?? date('Y'));

        if (empty($inputLastName) || empty($inputBrgy)) {
            return ['has_household_flags' => false, 'flags' => []];
        }

        // Candidates: same surname + same barangay, different first name.
        if ($candidates === null) {
            $query = Beneficiary::with(['beneficiaryPrograms.program'])
                ->whereRaw('LOWER(TRIM(last_name)) = ?', [$inputLastName])
                ->whereRaw('LOWER(TRIM(barangay)) = ?', [$inputBrgy]);

            if ($excludeId) {
                $query->where('id', '!=', $excludeId);
            }

            // Exclude records where the first name is identical (those are identity
            // duplicates handled by checkDuplicates, not household flags)
            $query->whereRaw('LOWER(TRIM(first_name)) != ?', [$inputFirstName]);

            $candidates = $query->get();
        } else {
            $candidates = $candidates->filter(function ($candidate) use ($inputLastName, $inputBrgy, $inputFirstName, $excludeId) {
                if ($excludeId && (int) $candidate->id === $excludeId) {
                    return false;
                }

                return mb_strtolower(trim((string) $candidate->last_name)) === $inputLastName
                    && mb_strtolower(trim((string) $candidate->barangay)) === $inputBrgy
                    && mb_strtolower(trim((string) $candidate->first_name)) !== $inputFirstName;
            })->values();
        }

        $flags = [];

        foreach ($candidates as $candidate) {
            // Verify candidate has active TUPAD enrollment for the same year
            $hasTupadSameYear = $candidate->beneficiaryPrograms
                ->filter(fn ($bp) => $bp->program?->code === 'TUPAD')
                ->filter(fn ($bp) => $bp->availment_year == $inputYear)
                ->filter(fn ($bp) => in_array($bp->status, ['pending', 'approved']))
                ->isNotEmpty();

            if (! $hasTupadSameYear) {
                continue;
            }

            $candAddress = mb_strtolower(trim($candidate->address ?? ''));
            $addressesMatch = $inputAddress !== '' && $candAddress !== '' && $inputAddress === $candAddress;

            $matchedFields = [];
            $matchedFields['household_surname'] = "Same Surname: \"{$candidate->last_name}\" in Barangay \"{$candidate->barangay}\"";
            $matchedFields['household_program'] = "Both enrolled in TUPAD for calendar year {$inputYear}";

            if ($addressesMatch) {
                // Same physical address → likely same house number → higher score
                $score = 65;
                $matchType = 'medium';
                $matchedFields['household_address'] = "SAME ADDRESS: Both records list identical address \"{$candidate->address}\" — likely SAME house number.";
            } else {
                // Different address or unspecified → medium score (50%)
                $score = 50;
                $matchType = 'medium';

                if (empty($inputAddress) && empty($candAddress)) {
                    $matchedFields['household_address'] = 'No Sitio/House Address specified on both records — Reviewer must confirm if applicants live in separate physical houses.';
                } elseif (empty($inputAddress) || empty($candAddress)) {
                    $newAddr = ! empty($inputAddress) ? ($data['address'] ?? '') : '(not specified)';
                    $existAddr = ! empty($candAddress) ? $candidate->address : '(not specified)';
                    $matchedFields['household_address'] = "Incomplete address details: New=\"{$newAddr}\" vs Existing=\"{$existAddr}\" — Sitio/House No. needed to confirm separate house numbers.";
                } else {
                    $rawNew = $data['address'] ?? '';
                    $matchedFields['household_address'] = "Different addresses detected: New=\"{$rawNew}\" vs Existing=\"{$candidate->address}\" — verify if truly separate house numbers.";
                }
            }

            $matchedFields['household_action'] = 'HOUSE NUMBER VERIFICATION NEEDED: Reviewer must confirm separate residency (e.g., Barangay Certificate, distinct Sitio/House Number).';

            $matchedBeneficiaryName = ! empty($candidate->full_name)
                ? (string) $candidate->full_name
                : trim(($candidate->last_name ?? '').', '.($candidate->first_name ?? '').' '.($candidate->middle_name ?? ''));

            $candDobStr = $candidate->date_of_birth ? $candidate->date_of_birth->format('Y-m-d') : null;
            $candAddress = ! empty($candidate->address) ? (string) $candidate->address : null;
            $candBarangay = ! empty($candidate->barangay) ? (string) $candidate->barangay : null;
            $candMunicipality = ! empty($candidate->municipality) ? (string) $candidate->municipality : null;

            $flags[] = [
                'matched_beneficiary' => $candidate,
                'matched_beneficiary_id' => (int) $candidate->id,
                'matched_beneficiary_name' => $matchedBeneficiaryName,
                'full_name' => $matchedBeneficiaryName,
                'last_name' => (string) $candidate->last_name,
                'first_name' => (string) $candidate->first_name,
                'existing_dob' => $candDobStr,
                'date_of_birth' => $candDobStr,
                'existing_address' => $candAddress,
                'address' => $candAddress,
                'existing_barangay' => $candBarangay,
                'barangay' => $candBarangay,
                'existing_municipality' => $candMunicipality,
                'municipality' => $candMunicipality,
                'match_score' => $score,
                'match_type' => $matchType,
                'matched_fields' => $matchedFields,
                'household_match_flag' => true,
                'is_household_match' => true,
                'last_availment' => "TUPAD {$inputYear}",
            ];
        }

        // Sort by score descending
        usort($flags, fn ($a, $b) => $b['match_score'] <=> $a['match_score']);

        return [
            'has_household_flags' => count($flags) > 0,
            'flags' => $flags,
            'matched_beneficiary_name' => ! empty($flags) ? (string) $flags[0]['matched_beneficiary_name'] : null,
        ];
    }

    /**
     * Create DuplicateFlag records for a saved beneficiary.
     */
    public function recordDuplicateFlags(Beneficiary $beneficiary, array $flags, string $status = 'pending', ?string $remarks = null, ?int $reviewedBy = null): void
    {
        foreach ($flags as $flag) {
            $flagMatchedId = $flag['matched_beneficiary_id'] ?? ($flag['matched_beneficiary'] ? $flag['matched_beneficiary']->id : null);
            if (! $flagMatchedId || $flagMatchedId == $beneficiary->id) {
                continue;
            }

            DuplicateFlag::updateOrCreate(
                [
                    'beneficiary_id' => $beneficiary->id,
                    'matched_beneficiary_id' => $flagMatchedId,
                ],
                [
                    'match_score' => $flag['match_score'] ?? 75,
                    'match_type' => $flag['match_type'] ?? 'medium',
                    'matched_fields' => $flag['matched_fields'] ?? [],
                    'household_match_flag' => $flag['household_match_flag'] ?? false,
                    'status' => $status,
                    'remarks' => $remarks,
                    'reviewed_by' => $reviewedBy,
                ]
            );
        }
    }

    /**
     * Clean and normalize string inputs by trimming extra spaces, collapsing multiple spaces,
     * and stripping trailing/leading non-alphanumeric punctuation.
     * e.g., converts "GONZALES, MARIA CLARA ." to "gonzales, maria clara".
     */
    public static function normalizeNameString(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $str = mb_strtolower(trim($value));
        if ($str === '') {
            return '';
        }

        // Replace non-breaking spaces
        $str = str_replace(["\xc2\xa0", "\u{00a0}"], ' ', $str);

        // Strip leading non-alphanumeric punctuation
        $str = preg_replace('/^[^\p{L}\p{N}]+/u', '', $str);

        // Strip trailing non-alphanumeric punctuation and trailing spaces (dots, commas, hyphens, etc.)
        $str = preg_replace('/[^\p{L}\p{N}]+$/u', '', $str);

        // Remove isolated punctuation surrounded by spaces
        $str = preg_replace('/\s+[^\p{L}\p{N}]+\s+/u', ' ', $str);

        // Collapse multiple spaces
        $str = preg_replace('/\s+/', ' ', $str);

        return trim($str);
    }

    /**
     * Separate any generational suffix (Jr., Sr., Junior, Senior, II, III, IV) from normalized first and last names.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    public static function extractBaseNameAndSuffix(string $firstName, string $lastName, string $extension = ''): array
    {
        $suffixMap = [
            'jr' => 'jr',
            'junior' => 'jr',
            'sr' => 'sr',
            'senior' => 'sr',
            'ii' => 'ii',
            'iii' => 'iii',
            'iv' => 'iv',
        ];

        $detectedSuffix = '';
        $extClean = preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim($extension)));
        if ($extClean !== '' && isset($suffixMap[$extClean])) {
            $detectedSuffix = $suffixMap[$extClean];
        }

        $stripSuffixTokens = function (string $name) use ($suffixMap, &$detectedSuffix): string {
            $tokens = array_values(array_filter(explode(' ', $name), fn ($t) => $t !== ''));
            if (count($tokens) > 1) {
                $lastToken = preg_replace('/[^a-z0-9]/', '', end($tokens));
                if (isset($suffixMap[$lastToken])) {
                    $detectedSuffix = $suffixMap[$lastToken];
                    array_pop($tokens);
                }
            }

            return implode(' ', $tokens);
        };

        $baseFirst = $stripSuffixTokens($firstName);
        $baseLast = $stripSuffixTokens($lastName);

        return [$baseFirst, $baseLast, $detectedSuffix];
    }

    /**
     * Scan all active beneficiaries (or a specific subset of IDs, e.g., freshly restored records)
     * against the entire active masterlist, recording any missing duplicate/household flags
     * without duplicating mirrored pairs or re-opening already resolved flags.
     *
     * @param  array<int, int>|null  $targetIds
     * @return array{scanned: int, new_flags: int, updated_flags: int, exact_flags: int, flagged_beneficiaries: int}
     */
    public function scanBeneficiariesForDuplicates(?array $targetIds = null): array
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $allActive = Beneficiary::with(['beneficiaryPrograms.program'])->get();
        if ($allActive->count() < 2) {
            return [
                'scanned' => $allActive->count(),
                'new_flags' => 0,
                'updated_flags' => 0,
                'exact_flags' => 0,
                'flagged_beneficiaries' => 0,
            ];
        }

        $targetSet = $targetIds !== null
            ? array_flip(array_map('intval', $targetIds))
            : null;

        $targets = $targetSet !== null
            ? $allActive->filter(fn (Beneficiary $b) => isset($targetSet[(int) $b->id]))->values()
            : $allActive;

        if ($targets->isEmpty()) {
            return [
                'scanned' => 0,
                'new_flags' => 0,
                'updated_flags' => 0,
                'exact_flags' => 0,
                'flagged_beneficiaries' => 0,
            ];
        }

        // Build in-memory candidate buckets for fast O(N) lookups
        $index = $this->buildCandidateIndex($allActive);

        // Pre-load all existing flag pairs (symmetric key: min:max) to prevent mirror duplicates or re-opening resolved flags
        $existingPairs = [];
        $activeIds = $allActive->pluck('id')->all();
        DuplicateFlag::query()
            ->whereIn('beneficiary_id', $activeIds)
            ->whereIn('matched_beneficiary_id', $activeIds)
            ->get(['id', 'beneficiary_id', 'matched_beneficiary_id', 'match_score', 'status'])
            ->each(function (DuplicateFlag $flag) use (&$existingPairs): void {
                $minId = min((int) $flag->beneficiary_id, (int) $flag->matched_beneficiary_id);
                $maxId = max((int) $flag->beneficiary_id, (int) $flag->matched_beneficiary_id);
                $key = $minId.':'.$maxId;
                if (! isset($existingPairs[$key]) || (int) $flag->match_score > $existingPairs[$key]['match_score']) {
                    $existingPairs[$key] = [
                        'id' => (int) $flag->id,
                        'status' => (string) $flag->status,
                        'match_score' => (int) $flag->match_score,
                    ];
                }
            });

        $currentFiscalYear = (int) SystemSetting::get('current_fiscal_year', date('Y'));
        $now = now()->toDateTimeString();
        $rowsToInsert = [];
        $updatedFlags = 0;
        $exactFlags = 0;
        $flaggedBeneficiaryIds = [];

        foreach ($targets as $beneficiary) {
            $latestProgram = $beneficiary->beneficiaryPrograms
                ->sortByDesc(fn ($bp) => [(int) $bp->availment_year, (int) $bp->id])
                ->first();

            $programCode = strtoupper((string) ($latestProgram?->program?->code ?? 'TUPAD'));
            $availmentYear = (int) ($latestProgram?->availment_year ?? $currentFiscalYear);

            $payload = [
                'first_name' => $beneficiary->first_name,
                'middle_name' => $beneficiary->middle_name,
                'last_name' => $beneficiary->last_name,
                'extension_name' => $beneficiary->suffix,
                'suffix' => $beneficiary->suffix,
                'date_of_birth' => $beneficiary->date_of_birth?->format('Y-m-d'),
                'sex' => $beneficiary->sex,
                'government_id_number' => $beneficiary->government_id_number,
                'contact_number' => $beneficiary->contact_number,
                'address' => $beneficiary->address,
                'barangay' => $beneficiary->barangay,
                'municipality' => $beneficiary->municipality,
                'program_code' => $programCode,
                'availment_year' => $availmentYear,
            ];

            $pool = $this->lookupCandidatesForPayload($payload, $index);
            if ($pool->isEmpty()) {
                continue;
            }

            $dupCheck = $this->checkDuplicates($payload, (int) $beneficiary->id, $pool);
            $householdCheck = $this->checkHouseholdDuplicates($payload, (int) $beneficiary->id, $pool);

            $detectedFlags = [];

            if ($dupCheck['has_duplicates'] && ! $this->isEligiblePriorYearReturning($dupCheck, $programCode, $availmentYear)) {
                foreach ($dupCheck['flags'] as $f) {
                    $detectedFlags[] = $f;
                }
            }

            if ($householdCheck['has_household_flags']) {
                foreach ($householdCheck['flags'] as $hf) {
                    $detectedFlags[] = $hf;
                }
            }

            foreach ($detectedFlags as $flag) {
                $matchedId = (int) ($flag['matched_beneficiary_id'] ?? ($flag['matched_beneficiary']?->id ?? 0));
                if ($matchedId <= 0 || $matchedId === (int) $beneficiary->id) {
                    continue;
                }

                $minId = min((int) $beneficiary->id, $matchedId);
                $maxId = max((int) $beneficiary->id, $matchedId);
                $pairKey = $minId.':'.$maxId;
                $score = (int) ($flag['match_score'] ?? 75);
                $matchType = (string) ($flag['match_type'] ?? 'medium');
                $matchedFields = $flag['matched_fields'] ?? [];
                $isHousehold = (bool) ($flag['household_match_flag'] ?? false);

                if (isset($existingPairs[$pairKey])) {
                    $existing = $existingPairs[$pairKey];
                    // Never re-open flags that were already resolved/overridden by a validator
                    if ($existing['status'] !== 'pending') {
                        continue;
                    }
                    // Upgrade existing pending flag only if a strictly higher match score was found
                    if ($score > $existing['match_score'] && $existing['id'] > 0) {
                        DuplicateFlag::where('id', $existing['id'])->update([
                            'match_score' => $score,
                            'match_type' => $matchType,
                            'matched_fields' => json_encode($matchedFields),
                            'household_match_flag' => $isHousehold,
                            'updated_at' => $now,
                        ]);
                        $existingPairs[$pairKey]['match_score'] = $score;
                        $updatedFlags++;
                        if ($score >= 100) {
                            $exactFlags++;
                        }
                        $flaggedBeneficiaryIds[$maxId] = true;
                    }

                    continue;
                }

                $existingPairs[$pairKey] = [
                    'id' => 0,
                    'status' => 'pending',
                    'match_score' => $score,
                ];

                $rowsToInsert[] = [
                    'beneficiary_id' => $maxId,
                    'matched_beneficiary_id' => $minId,
                    'match_score' => $score,
                    'match_type' => $matchType,
                    'matched_fields' => json_encode($matchedFields),
                    'household_match_flag' => $isHousehold,
                    'status' => 'pending',
                    'remarks' => null,
                    'reviewed_by' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if ($score >= 100) {
                    $exactFlags++;
                }

                $flaggedBeneficiaryIds[$maxId] = true;
            }
        }

        if (! empty($rowsToInsert)) {
            foreach (array_chunk($rowsToInsert, 500) as $chunk) {
                DuplicateFlag::insert($chunk);
            }
        }

        if (! empty($flaggedBeneficiaryIds)) {
            BeneficiaryProgram::whereIn('beneficiary_id', array_keys($flaggedBeneficiaryIds))
                ->where('status', 'approved')
                ->update(['status' => 'pending']);
        }

        return [
            'scanned' => $targets->count(),
            'new_flags' => count($rowsToInsert),
            'updated_flags' => $updatedFlags,
            'exact_flags' => $exactFlags,
            'flagged_beneficiaries' => count($flaggedBeneficiaryIds),
        ];
    }

    /**
     * @param  array{has_duplicates: bool, flags: array, cross_program_conflicts?: array}  $dupCheck
     */
    protected function isEligiblePriorYearReturning(array $dupCheck, string $programCode, int $availmentYear): bool
    {
        if (strtoupper($programCode) === 'GIP' || empty($dupCheck['has_duplicates']) || empty($dupCheck['flags'])) {
            return false;
        }

        if (! empty($dupCheck['cross_program_conflicts'])) {
            return false;
        }

        foreach ($dupCheck['flags'] as $match) {
            $isReturning = ! empty($match['is_returning_beneficiary']);
            $sameProgramCurrentYear = ! empty($match['same_program_current_year']);
            $sameDob = ! empty($match['existing_dob']) && ! empty($match['input_dob']) && $match['existing_dob'] === $match['input_dob'];
            $latestYear = isset($match['latest_availment_year']) ? (int) $match['latest_availment_year'] : null;

            if (! $isReturning || $sameProgramCurrentYear || ! $sameDob || $latestYear === null || $latestYear >= $availmentYear) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  Collection<int, Beneficiary>  $candidates
     * @return array<string, array<string, list<Beneficiary>>>
     */
    protected function buildCandidateIndex(Collection $candidates): array
    {
        $byExactFull = [];
        $byExactLast = [];
        $byExactFirst = [];
        $byLast = [];
        $byFirst = [];
        $byGovId = [];

        foreach ($candidates as $candidate) {
            $rawLast = mb_strtolower(trim((string) $candidate->last_name));
            $rawFirst = mb_strtolower(trim((string) $candidate->first_name));
            $normLast = self::normalizeNameString($candidate->last_name);
            $normFirst = self::normalizeNameString($candidate->first_name);
            $cleanLast = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($normLast)));
            $cleanFirst = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($normFirst)));

            if ($rawLast !== '' && $rawFirst !== '') {
                $byExactFull[$rawLast.'|'.$rawFirst][] = $candidate;
            }
            if ($normLast !== '' && $normFirst !== '') {
                $byExactFull[$normLast.'|'.$normFirst][] = $candidate;
            }
            if ($cleanLast !== '' && $cleanFirst !== '') {
                $byExactFull[$cleanLast.'|'.$cleanFirst][] = $candidate;
            }

            if ($rawLast !== '') {
                $byExactLast[$rawLast][] = $candidate;
            }
            if ($normLast !== '') {
                $byExactLast[$normLast][] = $candidate;
            }
            if ($cleanLast !== '') {
                $byExactLast[$cleanLast][] = $candidate;
            }

            if ($rawFirst !== '') {
                $byExactFirst[$rawFirst][] = $candidate;
            }
            if ($normFirst !== '') {
                $byExactFirst[$normFirst][] = $candidate;
            }
            if ($cleanFirst !== '') {
                $byExactFirst[$cleanFirst][] = $candidate;
            }

            foreach ($this->extractSoundexKeys($normLast !== '' ? $normLast : $candidate->last_name) as $key) {
                $byLast[$key][] = $candidate;
            }
            foreach ($this->extractSoundexKeys($normFirst !== '' ? $normFirst : $candidate->first_name) as $key) {
                $byFirst[$key][] = $candidate;
            }

            $govId = ! empty($candidate->government_id_number)
                ? preg_replace('/[^a-zA-Z0-9]/', '', (string) $candidate->government_id_number)
                : '';
            if ($govId !== '' && strlen($govId) >= 5) {
                $byGovId[mb_strtolower($govId)][] = $candidate;
            }
        }

        return [
            'exact_full' => $byExactFull,
            'exact_last' => $byExactLast,
            'exact_first' => $byExactFirst,
            'last' => $byLast,
            'first' => $byFirst,
            'gov_id' => $byGovId,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, array<string, list<Beneficiary>>>  $index
     * @return Collection<int, Beneficiary>
     */
    protected function lookupCandidatesForPayload(array $payload, array $index): Collection
    {
        $pool = [];

        $payloadLast = (string) ($payload['last_name'] ?? '');
        $payloadFirst = (string) ($payload['first_name'] ?? '');

        $rawLast = mb_strtolower(trim($payloadLast));
        $rawFirst = mb_strtolower(trim($payloadFirst));
        $normLast = self::normalizeNameString($payloadLast);
        $normFirst = self::normalizeNameString($payloadFirst);
        $cleanLast = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($normLast)));
        $cleanFirst = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($normFirst)));

        if ($rawLast !== '' && $rawFirst !== '') {
            foreach ($index['exact_full'][$rawLast.'|'.$rawFirst] ?? [] as $c) {
                $pool[$c->id] = $c;
            }
        }
        if ($normLast !== '' && $normFirst !== '') {
            foreach ($index['exact_full'][$normLast.'|'.$normFirst] ?? [] as $c) {
                $pool[$c->id] = $c;
            }
        }
        if ($cleanLast !== '' && $cleanFirst !== '') {
            foreach ($index['exact_full'][$cleanLast.'|'.$cleanFirst] ?? [] as $c) {
                $pool[$c->id] = $c;
            }
            foreach ($index['exact_full'][$cleanFirst.'|'.$cleanLast] ?? [] as $c) {
                $pool[$c->id] = $c;
            }
        }

        foreach ([$rawLast, $normLast, $cleanLast] as $k) {
            if ($k !== '') {
                foreach ($index['exact_last'][$k] ?? [] as $c) {
                    $pool[$c->id] = $c;
                }
            }
        }

        foreach ([$rawFirst, $normFirst, $cleanFirst] as $k) {
            if ($k !== '') {
                foreach ($index['exact_first'][$k] ?? [] as $c) {
                    $pool[$c->id] = $c;
                }
            }
        }

        foreach ($this->extractSoundexKeys($normLast !== '' ? $normLast : $payloadLast) as $key) {
            foreach ($index['last'][$key] ?? [] as $c) {
                $pool[$c->id] = $c;
            }
        }

        foreach ($this->extractSoundexKeys($normFirst !== '' ? $normFirst : $payloadFirst) as $key) {
            foreach ($index['first'][$key] ?? [] as $c) {
                $pool[$c->id] = $c;
            }
        }

        $govId = ! empty($payload['government_id_number'])
            ? preg_replace('/[^a-zA-Z0-9]/', '', (string) $payload['government_id_number'])
            : '';
        if ($govId !== '' && strlen($govId) >= 5) {
            foreach ($index['gov_id'][mb_strtolower($govId)] ?? [] as $c) {
                $pool[$c->id] = $c;
            }
        }

        return collect(array_values($pool));
    }

    /**
     * @return list<string>
     */
    protected function extractSoundexKeys(?string $name): array
    {
        $normalized = self::normalizeNameString($name);
        if ($normalized === '') {
            return [];
        }

        $lowerAscii = mb_strtolower(Str::ascii($normalized));
        $keys = [];

        $whole = preg_replace('/[^a-z]/', '', $lowerAscii);
        if ($whole !== '') {
            $keys[soundex($whole)] = true;
        }

        foreach (preg_split('/[\s\-]+/', $lowerAscii, -1, PREG_SPLIT_NO_EMPTY) as $token) {
            $token = preg_replace('/[^a-z]/', '', $token);
            if ($token !== '') {
                $keys[soundex($token)] = true;
            }
        }

        return array_keys($keys);
    }
}
