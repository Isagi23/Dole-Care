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
     * Official 100-point weighted duplicate detection rubric (Full / Half / Zero).
     * Core Identity (80 pts): Last Name (20), Middle Name (20), Birthdate (20), Gov ID (20).
     * Supporting (20 pts): First Name (10), Address (10).
     *
     * @var array<string, array{label: string, max: int, group: string}>
     */
    public const SCORING_WEIGHTS = [
        'last_name' => ['label' => 'Last Name', 'max' => 20, 'group' => 'core'],
        'middle_name' => ['label' => 'Middle Name', 'max' => 20, 'group' => 'core'],
        'dob' => ['label' => 'Birthdate (B-Day)', 'max' => 20, 'group' => 'core'],
        'gov_id' => ['label' => 'Gov ID', 'max' => 20, 'group' => 'core'],
        'first_name' => ['label' => 'First Name', 'max' => 10, 'group' => 'supporting'],
        'address' => ['label' => 'Address', 'max' => 10, 'group' => 'supporting'],
    ];

    public const BAND_EXACT_MIN = 100;

    public const BAND_HIGH_MIN = 80;

    public const BAND_POSSIBLE_MIN = 55;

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
        $inputGovId = self::normalizeGovId($data['government_id_number'] ?? null);
        $inputContact = ! empty($data['contact_number']) ? preg_replace('/[^0-9]/', '', $data['contact_number']) : null;
        $inputMuni = mb_strtolower(trim($data['municipality'] ?? ''));
        $inputBrgy = mb_strtolower(trim($data['barangay'] ?? ''));

        $inputProgramCode = strtoupper($data['program_code'] ?? '');
        $inputYear = (int) ($data['availment_year'] ?? date('Y'));

        $threshold = (int) SystemSetting::get('duplicate_threshold', self::BAND_POSSIBLE_MIN);
        $effectiveThreshold = min($threshold, self::BAND_POSSIBLE_MIN);
        $enableDobCheck = SystemSetting::get('enable_exact_dob_check', '1') === '1';
        $enableGovIdCheck = SystemSetting::get('enable_gov_id_check', '1') === '1';

        [$inputBaseFirst, $inputBaseLast, $inputSuffix] = self::extractBaseNameAndSuffix($inputFirstName, $inputLastName, (string) ($data['extension_name'] ?? ''));

        foreach ($candidates as $candidate) {
            $matchedFields = [];
            $scoreBreakdown = [];

            $candLastName = self::normalizeNameString($candidate->last_name ?? '');
            $candFirstName = self::normalizeNameString($candidate->first_name ?? '');
            $candMiddleName = self::normalizeNameString($candidate->middle_name ?? '');

            $cleanCandLast = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($candLastName)));
            $cleanCandFirst = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($candFirstName)));

            [$candBaseFirst, $candBaseLast, $candSuffix] = self::extractBaseNameAndSuffix($candFirstName, $candLastName, (string) ($candidate->suffix ?? ''));

            // -----------------------------------------------------------------
            // 1. First Name (max 10 pts) & Last Name (max 20 pts)
            // -----------------------------------------------------------------
            $firstNameScore = 0;
            $firstNameReason = null;
            $lastNameScore = 0;
            $lastNameReason = null;

            $isExactNameMatch = false;
            $hasSuffixMismatch = false;
            $isTransposedNameMatch = false;
            $isCompoundSurnameMatch = false;
            $isPrimaryTokenMatch = false;

            $inputFirstTokens = array_values(array_filter(preg_split('/\s+/', $inputFirstName, -1, PREG_SPLIT_NO_EMPTY)));
            $candFirstTokens = array_values(array_filter(preg_split('/\s+/', $candFirstName, -1, PREG_SPLIT_NO_EMPTY)));
            $cleanPrimaryIn = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($inputFirstTokens[0] ?? '')));
            $cleanPrimaryCand = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($candFirstTokens[0] ?? '')));

            $lastLev = (! empty($cleanInputLast) && ! empty($cleanCandLast)) ? levenshtein($cleanInputLast, $cleanCandLast) : 99;
            $lastMetaMatch = (! empty($cleanInputLast) && ! empty($cleanCandLast)) &&
                (metaphone($cleanInputLast) === metaphone($cleanCandLast) || soundex($cleanInputLast) === soundex($cleanCandLast));

            $isTransposedSwap = (
                (! empty($cleanInputLast) && ! empty($cleanCandFirst) && $cleanInputLast === $cleanCandFirst) &&
                (! empty($cleanInputFirst) && ! empty($cleanCandLast) && $cleanInputFirst === $cleanCandLast)
            ) || (
                (! empty($cleanInputLast) && ! empty($candFirstName) && (explode(' ', $candFirstName)[0] === $inputLastName || str_contains($candFirstName, $inputLastName))) &&
                (! empty($cleanCandLast) && ! empty($inputFirstName) && (explode(' ', $inputFirstName)[0] === $candLastName || str_contains($inputFirstName, $candLastName)))
            );

            // Evaluate First Name (up to 10 pts)
            $isExactFirst = (! empty($inputFirstName) && ! empty($candFirstName) && $inputFirstName === $candFirstName)
                || (! empty($cleanInputFirst) && ! empty($cleanCandFirst) && $cleanInputFirst === $cleanCandFirst);
            $isBaseFirstMatch = ! empty($inputBaseFirst) && ! empty($candBaseFirst) && $inputBaseFirst === $candBaseFirst;

            if ($isExactFirst || $isBaseFirstMatch) {
                $firstNameScore = 10;
                $firstNameReason = 'Exact First Name match';
            } elseif ($isTransposedSwap) {
                $isTransposedNameMatch = true;
                $firstNameScore = 10;
                $firstNameReason = 'Transposed First Name match (swapped with Last Name)';
            } else {
                if (! empty($cleanPrimaryIn) && ! empty($cleanCandFirst) && (soundex($cleanPrimaryIn) === soundex($cleanCandFirst) || levenshtein($cleanPrimaryIn, $cleanCandFirst) <= 2)) {
                    $isPrimaryTokenMatch = true;
                } elseif (! empty($cleanPrimaryCand) && ! empty($cleanInputFirst) && (soundex($cleanPrimaryCand) === soundex($cleanInputFirst) || levenshtein($cleanPrimaryCand, $cleanInputFirst) <= 2)) {
                    $isPrimaryTokenMatch = true;
                } elseif (! empty($cleanPrimaryIn) && ! empty($cleanPrimaryCand) && (soundex($cleanPrimaryIn) === soundex($cleanPrimaryCand) || levenshtein($cleanPrimaryIn, $cleanPrimaryCand) <= 2)) {
                    $isPrimaryTokenMatch = true;
                } else {
                    foreach ($inputFirstTokens as $tIn) {
                        $cIn = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($tIn)));
                        if ($cIn === '') {
                            continue;
                        }
                        foreach ($candFirstTokens as $tCand) {
                            $cCand = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($tCand)));
                            if ($cCand === '') {
                                continue;
                            }
                            if (soundex($cIn) === soundex($cCand) || levenshtein($cIn, $cCand) <= 2) {
                                $isPrimaryTokenMatch = true;
                                break 2;
                            }
                        }
                    }
                }

                $firstSimPercent = 0.0;
                if (! empty($cleanInputFirst) && ! empty($cleanCandFirst)) {
                    similar_text($cleanInputFirst, $cleanCandFirst, $firstSimPercent);
                }

                if ($isPrimaryTokenMatch) {
                    $firstNameScore = 5;
                    $firstNameReason = 'First Name typo / partial match (Half)';
                } elseif ($firstSimPercent >= 75) {
                    $firstNameScore = 5;
                    $firstNameReason = sprintf('First Name spelling similarity (%.0f%%, Half)', $firstSimPercent);
                }
            }

            // Evaluate Last Name (up to 20 pts — Full 20 / Half 10 / Zero 0)
            $isExactLast = (! empty($inputLastName) && ! empty($candLastName) && $inputLastName === $candLastName)
                || (! empty($cleanInputLast) && ! empty($cleanCandLast) && $cleanInputLast === $cleanCandLast);
            $isBaseLastMatch = ! empty($inputBaseLast) && ! empty($candBaseLast) && $inputBaseLast === $candBaseLast;

            if ($isExactLast && $inputSuffix === $candSuffix) {
                $lastNameScore = 20;
                $lastNameReason = 'Exact Last Name match';
            } elseif (($isExactLast || $isBaseLastMatch) && $inputSuffix !== $candSuffix) {
                $hasSuffixMismatch = true;
                $lastNameScore = 10;
                $lastNameReason = 'Last Name match with missing/different suffix (Jr./Sr./III, Half)';
            } elseif ($isTransposedSwap) {
                $isTransposedNameMatch = true;
                $lastNameScore = 20;
                $lastNameReason = 'Transposed Last Name match (swapped with First Name)';
            } else {
                $inputLastTokens = preg_split('/[\s\-]+/', $inputLastName, -1, PREG_SPLIT_NO_EMPTY);
                $candLastTokens = preg_split('/[\s\-]+/', $candLastName, -1, PREG_SPLIT_NO_EMPTY);

                $hasCompoundMatch = false;
                if ($firstNameScore > 0) {
                    if (
                        (! empty($cleanInputLast) && ! empty($cleanCandLast) && (str_contains($cleanInputLast, $cleanCandLast) || str_contains($cleanCandLast, $cleanInputLast))) ||
                        ! empty(array_intersect($inputLastTokens, $candLastTokens))
                    ) {
                        $hasCompoundMatch = true;
                    }
                }

                if ($hasCompoundMatch) {
                    $isCompoundSurnameMatch = true;
                    $lastNameScore = 10;
                    $lastNameReason = 'Compound / Maiden Last Name match (Half)';
                } elseif ($lastLev <= 2 || $lastMetaMatch) {
                    $lastNameScore = 10;
                    $lastNameReason = 'Last Name typo / phonetic match (Half)';
                }
            }

            if ($isExactFirst && $isExactLast && $inputSuffix === $candSuffix) {
                $isExactNameMatch = true;
            }

            if ($firstNameScore > 0) {
                $scoreBreakdown['first_name'] = [
                    'label' => self::SCORING_WEIGHTS['first_name']['label'],
                    'points' => $firstNameScore,
                    'max' => self::SCORING_WEIGHTS['first_name']['max'],
                    'reason' => $firstNameReason,
                ];
                $matchedFields['first_name'] = "{$firstNameReason} ({$firstNameScore}/10 pts)";
            }

            if ($lastNameScore > 0) {
                $scoreBreakdown['last_name'] = [
                    'label' => self::SCORING_WEIGHTS['last_name']['label'],
                    'points' => $lastNameScore,
                    'max' => self::SCORING_WEIGHTS['last_name']['max'],
                    'reason' => $lastNameReason,
                ];
                $matchedFields['last_name'] = "{$lastNameReason} ({$lastNameScore}/20 pts)";
            }

            if ($firstNameScore > 0 && $lastNameScore > 0) {
                $namePointsTotal = $firstNameScore + $lastNameScore;
                if ($isExactNameMatch) {
                    $matchedFields['name'] = "Exact First & Last Name match ({$namePointsTotal}/30 pts)";
                } elseif ($hasSuffixMismatch) {
                    $matchedFields['name'] = "Same Name with Missing/Different Suffix (Jr./Sr./III) ({$namePointsTotal}/30 pts)";
                } elseif ($isTransposedNameMatch) {
                    $matchedFields['name'] = "Transposed Name match (Swapped First & Last Name) ({$namePointsTotal}/30 pts)";
                } elseif ($isCompoundSurnameMatch) {
                    $matchedFields['name'] = "Compound / Maiden Name variation match ({$namePointsTotal}/30 pts)";
                } else {
                    $matchedFields['name'] = "Similar First & Last Name match ({$namePointsTotal}/30 pts)";
                }
            }

            // -----------------------------------------------------------------
            // 2. Middle Name Match (max 20 pts)
            // -----------------------------------------------------------------
            $middleNameScore = 0;
            $middleNameReason = null;
            $cleanInputMiddle = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($inputMiddleName)));
            $cleanCandMiddle = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($candMiddleName)));
            $hasDifferentMiddleName = false;

            if (! empty($cleanInputMiddle) && ! empty($cleanCandMiddle)) {
                $isInitialMatch = (strlen($cleanInputMiddle) === 1 && str_starts_with($cleanCandMiddle, $cleanInputMiddle))
                    || (strlen($cleanCandMiddle) === 1 && str_starts_with($cleanInputMiddle, $cleanCandMiddle));

                if ($cleanInputMiddle === $cleanCandMiddle) {
                    $middleNameScore = 20;
                    $middleNameReason = 'Exact Middle Name match';
                } elseif (
                    $isInitialMatch ||
                    soundex($cleanInputMiddle) === soundex($cleanCandMiddle) ||
                    levenshtein($cleanInputMiddle, $cleanCandMiddle) <= 1
                ) {
                    $middleNameScore = 10;
                    $middleNameReason = $isInitialMatch ? 'Middle Initial match (Half)' : 'Middle Name typo / phonetic match (Half)';
                } else {
                    $hasDifferentMiddleName = true;
                    $matchedFields['middle_name_discrepancy'] = sprintf(
                        'Different Middle Name ("%s" vs "%s") — 0/20 pts',
                        $candidate->middle_name ?? 'N/A',
                        $data['middle_name'] ?? 'N/A'
                    );
                }
            }

            if ($middleNameScore > 0) {
                $scoreBreakdown['middle_name'] = [
                    'label' => self::SCORING_WEIGHTS['middle_name']['label'],
                    'points' => $middleNameScore,
                    'max' => self::SCORING_WEIGHTS['middle_name']['max'],
                    'reason' => $middleNameReason,
                ];
                $matchedFields['middle_name'] = "{$middleNameReason} ({$middleNameScore}/20 pts)";
            }

            // -----------------------------------------------------------------
            // 3. Birthdate / B-Day Match (max 20 pts)
            // -----------------------------------------------------------------
            $dobScore = 0;
            $dobReason = null;
            $candDob = $candidate->date_of_birth ? $candidate->date_of_birth->format('Y-m-d') : null;
            $isSameDob = ($enableDobCheck && $inputDob && $candDob && $inputDob === $candDob);

            if ($enableDobCheck && $inputDob && $candDob) {
                if ($isSameDob) {
                    $dobScore = 20;
                    $dobReason = 'Exact Birthdate match';
                } elseif (
                    date('Y', strtotime($inputDob)) === date('Y', strtotime($candDob)) &&
                    date('m-d', strtotime($inputDob)) === date('d-m', strtotime($candDob))
                ) {
                    $dobScore = 10;
                    $dobReason = 'Inverted Month-Day Birthdate (Half)';
                } elseif (levenshtein($inputDob, $candDob) === 1) {
                    $dobScore = 10;
                    $dobReason = 'Near Birthdate match — single-digit typo (Half)';
                } elseif (
                    date('Y-m', strtotime($inputDob)) === date('Y-m', strtotime($candDob)) &&
                    abs((int) date('d', strtotime($inputDob)) - (int) date('d', strtotime($candDob))) <= 3
                ) {
                    $dayDiff = abs((int) date('d', strtotime($inputDob)) - (int) date('d', strtotime($candDob)));
                    $dobScore = 10;
                    $dobReason = sprintf('Near Birthdate match — differs by %d day(s) (Half)', $dayDiff);
                }
            }

            if ($dobScore > 0) {
                $scoreBreakdown['dob'] = [
                    'label' => self::SCORING_WEIGHTS['dob']['label'],
                    'points' => $dobScore,
                    'max' => self::SCORING_WEIGHTS['dob']['max'],
                    'reason' => $dobReason,
                ];
                $matchedFields['dob'] = "{$dobReason} ({$dobScore}/20 pts)";
            }

            // -----------------------------------------------------------------
            // 4. Government ID Match (max 20 pts — ignores PCN:/ID: prefixes & symbols)
            // -----------------------------------------------------------------
            $govIdScore = 0;
            $candGovId = self::normalizeGovId($candidate->government_id_number);
            $isSameGovId = ($enableGovIdCheck && $inputGovId !== null && $candGovId !== null && $inputGovId === $candGovId);

            if ($isSameGovId) {
                $govIdScore = 20;
                $scoreBreakdown['gov_id'] = [
                    'label' => self::SCORING_WEIGHTS['gov_id']['label'],
                    'points' => $govIdScore,
                    'max' => self::SCORING_WEIGHTS['gov_id']['max'],
                    'reason' => 'Exact Government ID Number match',
                ];
                $matchedFields['gov_id'] = 'Exact Government ID Number match (20/20 pts)';
            }

            // -----------------------------------------------------------------
            // 5. Address Match (max 10 pts)
            // -----------------------------------------------------------------
            $addressScore = 0;
            $addressReason = null;
            $candMuni = mb_strtolower(trim($candidate->municipality ?? ''));
            $candBrgy = mb_strtolower(trim($candidate->barangay ?? ''));
            $isSameMuni = ($inputMuni !== '' && $candMuni !== '' && $inputMuni === $candMuni);
            $isSameAddress = ($isSameMuni && $inputBrgy !== '' && $candBrgy !== '' && $inputBrgy === $candBrgy);

            if ($isSameAddress) {
                $addressScore = 10;
                $addressReason = 'Same Municipality & Barangay';
            } elseif ($isSameMuni) {
                $addressScore = 5;
                $addressReason = 'Same Municipality ('.($candidate->municipality ?? '').')';
            }

            if ($addressScore > 0) {
                $scoreBreakdown['address'] = [
                    'label' => self::SCORING_WEIGHTS['address']['label'],
                    'points' => $addressScore,
                    'max' => self::SCORING_WEIGHTS['address']['max'],
                    'reason' => $addressReason,
                ];
                $matchedFields['address'] = "{$addressReason} ({$addressScore}/10 pts)";
            }

            // -----------------------------------------------------------------
            // 6. Composite Weighted Score (exact sum of the 6 areas = 0..100)
            // -----------------------------------------------------------------
            $score = min(100, $firstNameScore + $middleNameScore + $lastNameScore + $dobScore + $addressScore + $govIdScore);

            if (! empty($scoreBreakdown)) {
                $matchedFields['score_breakdown'] = $scoreBreakdown;
            }

            // Contextual alerts & flagging triggers (total score always equals sum of 6 areas)
            $isSameNameDifferentIdentity = false;
            if ($isExactNameMatch) {
                $isSameNameDifferentIdentity = (! $isSameDob || ! $isSameGovId || $hasDifferentMiddleName);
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

            if ($isTransposedNameMatch && $isSameDob) {
                $matchedFields['transposed_alert'] = sprintf(
                    'Transposed Name Match (Swapped First and Last Name) with matching Date of Birth (%s)',
                    $candDob ?? 'N/A'
                );
            }

            if ($isCompoundSurnameMatch && $isSameDob) {
                $matchedFields['compound_alert'] = sprintf(
                    'Compound / Maiden Name Match (%s vs %s) with matching Date of Birth (%s)',
                    $candidate->last_name,
                    $data['last_name'] ?? '',
                    $candDob ?? 'N/A'
                );
            }

            if ($hasSuffixMismatch) {
                $matchedFields['suffix_discrepancy'] = 'Missing or different generational suffix (Jr./Sr./III) detected';
            }

            $inputFirstToken = $inputFirstTokens[0] ?? '';
            $candFirstToken = $candFirstTokens[0] ?? '';
            $isExactFirstTokenSameSurname = false;

            if (! $isExactNameMatch && ! empty($cleanInputLast) && $cleanInputLast === $cleanCandLast) {
                $sharedExactFirstTokens = array_values(array_intersect($inputFirstTokens, $candFirstTokens));
                $isExactWordOverlap = ! empty($sharedExactFirstTokens)
                    || (! empty($inputFirstToken) && ! empty($candFirstToken) && $inputFirstToken === $candFirstToken);

                if ($isExactWordOverlap) {
                    $isExactFirstTokenSameSurname = true;
                    if (! $isSameDob || ! $isSameGovId) {
                        $isSameNameDifferentIdentity = true;
                        $matchedFields['fuzzy_token_alert'] = sprintf(
                            'Partial First Name Match on Same Surname ("%s, %s" vs "%s, %s")',
                            $candidate->last_name,
                            $candidate->first_name,
                            $data['last_name'] ?? '',
                            $data['first_name'] ?? ''
                        );
                    }
                }
            }

            $isSameSurname = (! empty($cleanInputLast) && ! empty($cleanCandLast) && $cleanInputLast === $cleanCandLast);
            $isLocationSurnameDobMatch = $isSameSurname && $isSameMuni && $dobScore > 0 && $firstNameScore > 0;

            $isExactMatch = ($score >= self::BAND_EXACT_MIN);
            if ($isExactMatch) {
                $matchedFields['exact'] = 'Exact 100/100 Match across Last Name (20), Middle Name (20), Birthdate (20), Gov ID (20), First Name (10), and Address (10)';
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
            $isCompoundAlert = ($isCompoundSurnameMatch && $isSameDob);
            $isGovIdAlert = $isSameGovId;

            if ($score >= $effectiveThreshold || $isExactMatch || $isExactNameMatch || $hasSuffixMismatch || $isLocationSurnameDobMatch || $isTransposedAlert || $isCompoundAlert || $isExactFirstTokenSameSurname || $isGovIdAlert) {
                $matchType = 'low';
                if ($isExactMatch || $score >= self::BAND_EXACT_MIN) {
                    $matchType = 'exact';
                } elseif ($score >= self::BAND_HIGH_MIN) {
                    $matchType = 'high';
                } elseif ($score >= self::BAND_POSSIBLE_MIN) {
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
                if (($isExactMatch || $score >= 70 || ($isExactNameMatch && $isSameDob)) && ! $alreadyEnrolledCurrentYear && $candidate->beneficiaryPrograms->isNotEmpty()) {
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
                    'score_breakdown' => $scoreBreakdown,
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
     * Normalize Government ID numbers by stripping common label prefixes
     * (e.g. "PCN:", "ID:", "CRN:") and punctuation so identical IDs always match.
     */
    public static function normalizeGovId(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $withoutPrefix = preg_replace('/^(?:PCN|CRN|ID|TIN|SSS|NO\.?)\s*[:#\-]?\s*/i', '', $trimmed);
        $clean = strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', (string) $withoutPrefix));

        if ($clean === '' || in_array($clean, ['NA', 'NONE', '0'], true)) {
            return null;
        }

        return $clean;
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
        $updatedPairsThisScan = [];
        $activeIds = $allActive->pluck('id')->all();
        DuplicateFlag::query()
            ->whereIn('beneficiary_id', $activeIds)
            ->whereIn('matched_beneficiary_id', $activeIds)
            ->get(['id', 'beneficiary_id', 'matched_beneficiary_id', 'match_score', 'match_type', 'matched_fields', 'status'])
            ->each(function (DuplicateFlag $flag) use (&$existingPairs): void {
                $minId = min((int) $flag->beneficiary_id, (int) $flag->matched_beneficiary_id);
                $maxId = max((int) $flag->beneficiary_id, (int) $flag->matched_beneficiary_id);
                $key = $minId.':'.$maxId;
                $hasBreakdown = is_array($flag->matched_fields) && isset($flag->matched_fields['score_breakdown']);
                if (! isset($existingPairs[$key]) || (int) $flag->match_score > $existingPairs[$key]['match_score']) {
                    $existingPairs[$key] = [
                        'id' => (int) $flag->id,
                        'status' => (string) $flag->status,
                        'match_score' => (int) $flag->match_score,
                        'match_type' => (string) $flag->match_type,
                        'has_breakdown' => $hasBreakdown,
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

                    $alreadyRefreshed = isset($updatedPairsThisScan[$pairKey]);
                    $needsRefresh = ! $alreadyRefreshed && (
                        $score !== $existing['match_score']
                        || $matchType !== ($existing['match_type'] ?? '')
                        || ! ($existing['has_breakdown'] ?? false)
                    );
                    $isHigherUpgrade = $alreadyRefreshed && $score > $existing['match_score'];

                    if (($needsRefresh || $isHigherUpgrade) && $existing['id'] > 0) {
                        DuplicateFlag::where('id', $existing['id'])->update([
                            'match_score' => $score,
                            'match_type' => $matchType,
                            'matched_fields' => json_encode($matchedFields),
                            'household_match_flag' => $isHousehold,
                            'updated_at' => $now,
                        ]);
                        $existingPairs[$pairKey]['match_score'] = $score;
                        $existingPairs[$pairKey]['match_type'] = $matchType;
                        $existingPairs[$pairKey]['has_breakdown'] = true;
                        $updatedPairsThisScan[$pairKey] = true;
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

            $govId = self::normalizeGovId($candidate->government_id_number);
            if ($govId !== null && strlen($govId) >= 5) {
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

        $govId = self::normalizeGovId($payload['government_id_number'] ?? null);
        if ($govId !== null && strlen($govId) >= 5) {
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
