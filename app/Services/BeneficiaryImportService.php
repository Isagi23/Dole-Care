<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\BeneficiaryProgram;
use App\Models\ImportLog;
use App\Models\Program;
use App\Models\Project;
use App\Models\TupadProfile;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReader;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class BeneficiaryImportService
{
    public function __construct(
        protected DuplicateDetectionService $duplicateService
    ) {}

    /**
     * Import beneficiaries from Excel/CSV file using dynamic header resolution and auto-detected row ranges.
     */
    public function import(string $filePath, string $programCode = 'TUPAD', ?int $startRow = null, ?int $endRow = null): ImportLog
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $fileName = basename($filePath);
        $importLog = ImportLog::create([
            'user_id' => auth()->id(),
            'filename' => $fileName,
            'status' => 'processing',
            'total_rows' => 0,
            'imported_rows' => 0,
            'failed_rows' => 0,
            'error_log' => [],
        ]);

        $program = Program::where('code', strtoupper($programCode))->first();
        if (! $program) {
            $importLog->update([
                'status' => 'failed',
                'error_log' => [['row' => 0, 'error' => "Invalid program code {$programCode}"]],
            ]);

            return $importLog;
        }

        $reader = IOFactory::createReaderForFile($filePath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($filePath);
        $worksheet = $spreadsheet->getActiveSheet();
        $highestRow = $worksheet->getHighestRow();

        // Auto-detect header row, start row, and column mapping dynamically
        $detection = $this->detectStartRowAndMapping($worksheet, $programCode);
        $columnMap = $detection['column_map'];
        $effectiveStartRow = ($startRow !== null && $startRow > 0) ? $startRow : $detection['start_row'];

        $imported = 0;
        $failed = 0;
        $skippedFooterRows = 0;
        $consecutiveEmptyRows = 0;
        $errors = [];

        // Data loop starting from auto-detected start row, stopping at end_row (if set) or footer/end of sheet
        $lastRow = ($endRow !== null && $endRow <= $highestRow) ? $endRow : $highestRow;
        for ($row = $effectiveStartRow; $row <= $lastRow; $row++) {
            $noVal = $this->cleanValue($this->getMappedValue($worksheet, $columnMap, 'no', $row, 'A'));
            $lastName = $this->cleanValue($this->getMappedValue($worksheet, $columnMap, 'last_name', $row, 'B'));
            $firstName = $this->cleanValue($this->getMappedValue($worksheet, $columnMap, 'first_name', $row, 'C'));
            $middleName = $this->cleanValue($this->getMappedValue($worksheet, $columnMap, 'middle_name', $row, 'D'));
            $suffix = $this->cleanValue($this->getMappedValue($worksheet, $columnMap, 'suffix', $row, 'E'));

            // Check if this row is a legend / footer / totals / sign-off section at the end of the sheet
            if ($this->isFooterOrLegendRow($noVal, $lastName, $firstName, $worksheet, $row)) {
                $skippedFooterRows++;
                // Stop reading rows automatically when encountering footer/totals
                break;
            }

            // Skip table header text rows gracefully (e.g. repeated page headers)
            if ($this->isHeaderRow($lastName, $firstName)) {
                continue;
            }

            // Skip blank empty rows gracefully and stop after consecutive empty rows
            if (empty($lastName) && empty($firstName)) {
                $consecutiveEmptyRows++;
                if ($consecutiveEmptyRows >= 4) {
                    // Stop reading after 4 consecutive empty rows
                    break;
                }

                continue;
            }

            $consecutiveEmptyRows = 0;
            $importLog->increment('total_rows');

            try {
                if (empty($lastName) || empty($firstName)) {
                    throw new \Exception('Beneficiary Last Name and First Name are required');
                }

                $rawDob = $this->getMappedValue($worksheet, $columnMap, 'date_of_birth', $row, 'F');
                $dob = $this->parseDate($rawDob);

                if (! $dob) {
                    $cleanDobStr = $this->cleanValue($rawDob) ?? 'blank';
                    throw new \Exception("Invalid Date of Birth: '{$cleanDobStr}'");
                }

                $sexVal = $this->cleanValue($this->getMappedValue($worksheet, $columnMap, 'sex', $row, 'Q'));
                $sex = 'Male';
                if ($sexVal) {
                    $sexLower = strtolower($sexVal);
                    if (str_starts_with($sexLower, 'f')) {
                        $sex = 'Female';
                    }
                }

                $rawCivilStatus = $this->getMappedValue($worksheet, $columnMap, 'civil_status', $row, 'R');
                $civilStatus = $this->normalizeCivilStatus($this->cleanValue($rawCivilStatus));

                $rawGovIdType = $this->getMappedValue($worksheet, $columnMap, 'government_id_type', $row, 'K');
                $govIdType = $this->normalizeGovIdType($this->cleanValue($rawGovIdType));

                $rawGovIdNumber = $this->getMappedValue($worksheet, $columnMap, 'government_id_number', $row, 'L');
                $govIdNumber = $this->cleanIdNumber($rawGovIdNumber);

                $rawContact = $this->getMappedValue($worksheet, $columnMap, 'contact_number', $row, 'M');
                $contact = $this->normalizeContactNumber($rawContact);

                $rawBarangay = $this->cleanValue($this->getMappedValue($worksheet, $columnMap, 'barangay', $row, 'G'));
                $rawMunicipality = $this->cleanValue($this->getMappedValue($worksheet, $columnMap, 'municipality', $row, 'H'));
                $rawProvince = $this->cleanValue($this->getMappedValue($worksheet, $columnMap, 'province', $row, 'I'));
                $rawDistrict = $this->cleanValue($this->getMappedValue($worksheet, $columnMap, 'district', $row, 'J'));
                $rawAddress = isset($columnMap['address']) ? $this->cleanValue($this->getMappedValue($worksheet, $columnMap, 'address', $row, '')) : null;

                $municipality = $rawMunicipality ? $this->normalizeMunicipality($rawMunicipality) : 'Pangantucan';
                $barangay = $rawBarangay ? ucwords(strtolower($rawBarangay)) : 'Central';
                $province = $rawProvince ? ucwords(strtolower($rawProvince)) : 'Bukidnon';
                $district = $rawDistrict ? trim($rawDistrict) : null;
                $address = $rawAddress;

                // Annex D TUPAD extra fields
                $epayment = $this->cleanValue($this->getMappedValue($worksheet, $columnMap, 'epayment_account_no', $row, 'N'));
                $rawBenType = $this->cleanValue($this->getMappedValue($worksheet, $columnMap, 'beneficiary_type', $row, 'O'));
                $benType = $this->normalizeBeneficiaryType($rawBenType);

                $occupation = $this->cleanValue($this->getMappedValue($worksheet, $columnMap, 'occupation', $row, 'P'));
                $monthlyIncome = $this->cleanValue($this->getMappedValue($worksheet, $columnMap, 'average_monthly_income', $row, 'T'));
                $dependentName = $this->cleanValue($this->getMappedValue($worksheet, $columnMap, 'dependent_name', $row, 'U'));
                $rawDepRelationship = $this->cleanValue($this->getMappedValue($worksheet, $columnMap, 'dependent_relationship', $row, 'V'));
                $dependentRelationship = $this->normalizeRelationship($rawDepRelationship);

                // Prepare Beneficiary Payload
                $payload = [
                    'first_name' => $firstName,
                    'middle_name' => $middleName,
                    'last_name' => $lastName,
                    'suffix' => $suffix,
                    'date_of_birth' => $dob->format('Y-m-d'),
                    'sex' => $sex,
                    'civil_status' => $civilStatus,
                    'government_id_type' => $govIdType,
                    'government_id_number' => $govIdNumber,
                    'contact_number' => $contact,
                    'address' => $address,
                    'barangay' => $barangay,
                    'municipality' => $municipality,
                    'province' => $province,
                    'district' => $district,
                    'program_code' => $programCode,
                    'availment_year' => (int) date('Y'),
                ];

                $age = $dob->age;
                $isSenior = $age >= 60;

                // Perform Duplicate Check before saving
                $dupCheck = $this->duplicateService->checkDuplicates($payload);
                $householdCheck = $this->duplicateService->checkHouseholdDuplicates($payload);

                DB::transaction(function () use ($payload, $firstName, $middleName, $lastName, $suffix, $dob, $isSenior, $program, $epayment, $benType, $occupation, $monthlyIncome, $dependentName, $dependentRelationship, $province, $district, $dupCheck, $householdCheck) {
                    $fullName = Beneficiary::buildFullName($firstName, $middleName, $lastName, $suffix);

                    $beneficiary = Beneficiary::create([
                        'full_name' => $fullName,
                        'first_name' => $firstName,
                        'middle_name' => $middleName,
                        'last_name' => $lastName,
                        'suffix' => $suffix,
                        'date_of_birth' => $dob->format('Y-m-d'),
                        'sex' => $payload['sex'],
                        'civil_status' => $payload['civil_status'],
                        'government_id_type' => $payload['government_id_type'],
                        'government_id_number' => $payload['government_id_number'],
                        'contact_number' => $payload['contact_number'],
                        'address' => $payload['address'],
                        'barangay' => $payload['barangay'],
                        'municipality' => $payload['municipality'],
                        'province' => $province,
                        'district' => $district,
                        'is_senior_citizen' => $isSenior,
                        'created_by' => auth()->id(),
                    ]);

                    $hasDupOrHousehold = $dupCheck['has_duplicates'] || $householdCheck['has_household_flags'];
                    $beneficiaryProgram = BeneficiaryProgram::create([
                        'beneficiary_id' => $beneficiary->id,
                        'program_id' => $program->id,
                        'availment_year' => (int) date('Y'),
                        'status' => $hasDupOrHousehold ? 'pending' : 'approved',
                    ]);

                    if ($program->code === 'TUPAD') {
                        TupadProfile::create([
                            'beneficiary_program_id' => $beneficiaryProgram->id,
                            'project_location_barangay' => $payload['barangay'],
                            'project_location_municipality' => $payload['municipality'],
                            'project_location_province' => $province,
                            'project_location_district' => $district,
                            'epayment_account_no' => $epayment,
                            'beneficiary_type' => $benType,
                            'occupation' => $occupation,
                            'average_monthly_income' => $monthlyIncome,
                            'dependent_name' => $dependentName,
                            'dependent_relationship' => $dependentRelationship,
                        ]);
                    }

                    if ($dupCheck['has_duplicates']) {
                        $this->duplicateService->recordDuplicateFlags($beneficiary, $dupCheck['flags'], 'pending');
                    }

                    if ($householdCheck['has_household_flags']) {
                        $this->duplicateService->recordDuplicateFlags($beneficiary, $householdCheck['flags'], 'pending');
                    }
                });

                $imported++;

            } catch (\Throwable $e) {
                $failed++;
                $errors[] = [
                    'row' => $row,
                    'name' => "{$lastName}, {$firstName}",
                    'error' => $e->getMessage(),
                ];
            }
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        $importLog->update([
            'imported_rows' => $imported,
            'failed_rows' => $failed,
            'error_log' => array_merge(
                [['info' => 'Column Mapping: '.json_encode($columnMap), 'skipped_footer_rows' => $skippedFooterRows]],
                $errors
            ),
            'status' => $failed === 0 ? 'completed' : ($imported > 0 ? 'completed' : 'failed'),
        ]);

        AuditLog::log([
            'action' => 'import',
            'model_type' => ImportLog::class,
            'model_id' => $importLog->id,
            'description' => "Imported {$imported} rows from {$fileName} for {$programCode} with {$failed} errors ({$skippedFooterRows} footer notes skipped)",
        ]);

        return $importLog;
    }

    /**
     * Auto-detect start data row, header rows, and column mapping dynamically.
     * Works universally across all programs (TUPAD, SPES, DILP, GIP).
     */
    public function detectStartRowAndMapping($worksheet, string $programCode = 'TUPAD'): array
    {
        $highestRow = $worksheet->getHighestRow();
        $scanMaxRow = min(50, $highestRow);
        $headerRow = null;

        // Scan rows to find the primary table header
        for ($r = 1; $r <= $scanMaxRow; $r++) {
            $rowValues = [];
            $hasNoHeaderCell = false;
            for ($col = 1; $col <= 26; $col++) {
                $colLetter = Coordinate::stringFromColumnIndex($col);
                $val = trim((string) $worksheet->getCell($colLetter.$r)->getValue());
                if ($val !== '') {
                    $lowerVal = strtolower($val);
                    $rowValues[] = $lowerVal;
                    if (in_array($lowerVal, ['no', 'no.', '#', 'seq', 'seq.', 'item', 'item no', 'item no.'], true)) {
                        $hasNoHeaderCell = true;
                    }
                }
            }

            if (count($rowValues) < 2) {
                continue;
            }

            $rowText = implode(' ', $rowValues);

            // Check if this row contains core header keywords
            $hasNameKeyword = str_contains($rowText, 'last name')
                || str_contains($rowText, 'first name')
                || str_contains($rowText, 'surname')
                || str_contains($rowText, 'given name')
                || str_contains($rowText, 'name of beneficiary')
                || str_contains($rowText, 'beneficiary name')
                || str_contains($rowText, 'full name')
                || str_contains($rowText, 'apelyido')
                || str_contains($rowText, 'pangalan');

            $hasStructureKeyword = $hasNoHeaderCell
                && count($rowValues) >= 3
                && (str_contains($rowText, 'sex') || str_contains($rowText, 'birth') || str_contains($rowText, 'dob') || str_contains($rowText, 'address') || str_contains($rowText, 'barangay') || str_contains($rowText, 'municipality') || str_contains($rowText, 'status'));

            if ($hasNameKeyword || $hasStructureKeyword) {
                $headerRow = $r;

                // Check if the immediately following row is a sub-header (e.g. Annex D Rows 14 & 15)
                if ($r < $scanMaxRow) {
                    $nextRowVals = [];
                    for ($c = 1; $c <= 26; $c++) {
                        $cLetter = Coordinate::stringFromColumnIndex($c);
                        $v = trim((string) $worksheet->getCell($cLetter.($r + 1))->getValue());
                        if (! empty($v)) {
                            $nextRowVals[] = strtolower($v);
                        }
                    }
                    $nextRowText = implode(' ', $nextRowVals);
                    if (str_contains($nextRowText, 'last name') || str_contains($nextRowText, 'first name') || str_contains($nextRowText, 'middle name') || str_contains($nextRowText, 'ext')) {
                        $headerRow = $r + 1;
                    }
                }

                break;
            }
        }

        // Determine Start Row
        if ($headerRow !== null) {
            $startRow = $headerRow + 1;
            $mappingScanRow = $headerRow;
        } else {
            // Safe fallback when header row is not found
            $startRow = ($programCode === 'TUPAD' && $highestRow >= 20) ? 16 : 2;
            $mappingScanRow = min(20, $highestRow);
        }

        $mappingMinRow = $headerRow !== null ? max(1, $headerRow - 1) : 1;
        $columnMap = $this->resolveHeaderMapping($worksheet, $mappingScanRow, $programCode, $mappingMinRow);

        return [
            'start_row' => $startRow,
            'header_row' => $headerRow,
            'column_map' => $columnMap,
            'profile' => strtoupper($programCode) === 'SPES'
                ? 'SPES Program-Specific Columns'
                : (strtoupper($programCode) === 'GIP' ? 'GIP Program-Specific Columns' : 'TUPAD / DILP Masterlist Columns'),
        ];
    }

    /**
     * Dynamically map column letters by scanning the header band,
     * restricted to program-specific columns for SPES and GIP.
     */
    protected function resolveHeaderMapping($worksheet, int $scanMaxRow = 20, string $programCode = 'TUPAD', int $scanMinRow = 1): array
    {
        $mapping = [];
        $code = strtoupper($programCode);
        $isSpes = $code === 'SPES';
        $isGip = $code === 'GIP';
        $maxCol = ($isSpes || $isGip) ? 20 : 30;

        for ($col = 1; $col <= $maxCol; $col++) {
            $colLetter = Coordinate::stringFromColumnIndex($col);
            $combinedArr = [];
            for ($r = $scanMinRow; $r <= $scanMaxRow; $r++) {
                $cellVal = trim((string) $worksheet->getCell($colLetter.$r)->getValue());
                if (! empty($cellVal)) {
                    $combinedArr[] = $cellVal;
                }
            }
            $combined = strtolower(implode(' ', $combinedArr));

            if (empty($combined)) {
                continue;
            }

            if (str_contains($combined, 'birthdate') || str_contains($combined, 'date of birth') || str_contains($combined, 'dob')) {
                $mapping['date_of_birth'] = $colLetter;
            } elseif (! $isSpes && ! $isGip && (str_contains($combined, 'relationship to dependent') || str_contains($combined, 'relationship with dependent') || str_contains($combined, 'relationship') || str_contains($combined, 'rel to dep') || str_contains($combined, 'dependent relationship'))) {
                $mapping['dependent_relationship'] = $colLetter;
            } elseif (! $isSpes && ! $isGip && (str_contains($combined, 'dependent') || str_contains($combined, 'dependents') || str_contains($combined, 'name of dependent') || str_contains($combined, 'micro-insurance'))) {
                $mapping['dependent_name'] = $colLetter;
            } elseif (! $isSpes && ! $isGip && (str_contains($combined, 'interested') || str_contains($combined, 'wage employment') || str_contains($combined, 'self-employment'))) {
                $mapping['interested_in_employment'] = $colLetter;
            } elseif (! $isSpes && ! $isGip && (str_contains($combined, 'skills training') || str_contains($combined, 'training needed'))) {
                $mapping['skills_training_needed'] = $colLetter;
            } elseif (str_contains($combined, 'last name') || str_contains($combined, 'surname') || str_contains($combined, 'apelyido')) {
                $mapping['last_name'] = $colLetter;
            } elseif (str_contains($combined, 'first name') || str_contains($combined, 'given name') || str_contains($combined, 'pangalan')) {
                $mapping['first_name'] = $colLetter;
            } elseif (str_contains($combined, 'full name') || str_contains($combined, 'name of beneficiary') || str_contains($combined, 'beneficiary name') || $combined === 'name') {
                $mapping['full_name'] = $colLetter;
            } elseif (str_contains($combined, 'middle name') || str_contains($combined, 'middle initial') || str_contains($combined, 'm.i.')) {
                $mapping['middle_name'] = $colLetter;
            } elseif (str_contains($combined, 'extension') || str_contains($combined, 'suffix') || str_contains($combined, 'exten') || str_contains($combined, 'extn') || str_contains($combined, 'ext.') || $combined === 'ext') {
                $mapping['suffix'] = $colLetter;
            } elseif (str_contains($combined, 'barangay') || str_contains($combined, 'brgy')) {
                $mapping['barangay'] = $colLetter;
            } elseif (str_contains($combined, 'city') || str_contains($combined, 'municipality') || str_contains($combined, 'mun.')) {
                $mapping['municipality'] = $colLetter;
            } elseif (str_contains($combined, 'province') || str_contains($combined, 'prov')) {
                $mapping['province'] = $colLetter;
            } elseif (str_contains($combined, 'district') || str_contains($combined, 'distric') || str_contains($combined, 'dist.')) {
                $mapping['district'] = $colLetter;
            } elseif (str_contains($combined, 'type of id') || str_contains($combined, 'id type') || str_contains($combined, 'kind of id') || str_contains($combined, 'gov id type') || str_contains($combined, 'government id type')) {
                $mapping['government_id_type'] = $colLetter;
            } elseif (str_contains($combined, 'id no') || str_contains($combined, 'id number') || str_contains($combined, 'id #') || str_contains($combined, 'government id number') || str_contains($combined, 'id_number') || str_contains($combined, 'id_no')) {
                $mapping['government_id_number'] = $colLetter;
            } elseif (str_contains($combined, 'contact') || str_contains($combined, 'mobile') || str_contains($combined, 'phone') || str_contains($combined, 'cellphone') || str_contains($combined, 'tel no')) {
                $mapping['contact_number'] = $colLetter;
            } elseif ($isSpes && (str_contains($combined, 'classification') || str_contains($combined, 'student status') || str_contains($combined, 'applicant type') || str_contains($combined, 'category') || str_contains($combined, 'osy') || str_contains($combined, 'school'))) {
                if (str_contains($combined, 'school')) {
                    $mapping['school'] = $colLetter;
                } else {
                    $mapping['spes_classification'] = $colLetter;
                }
            } elseif ($isGip && (str_contains($combined, 'duration') || str_contains($combined, 'months') || str_contains($combined, 'period'))) {
                $mapping['internship_duration'] = $colLetter;
            } elseif (($isSpes || $isGip) && (str_contains($combined, 'education') || str_contains($combined, 'attainment') || str_contains($combined, 'course') || str_contains($combined, 'grade'))) {
                $mapping['educational_attainment'] = $colLetter;
            } elseif (! $isSpes && ! $isGip && (str_contains($combined, 'e-payment') || str_contains($combined, 'epayment') || str_contains($combined, 'account no'))) {
                $mapping['epayment_account_no'] = $colLetter;
            } elseif (! $isSpes && ! $isGip && (str_contains($combined, 'type of beneficiary') || str_contains($combined, 'beneficiary type') || str_contains($combined, 'sector') || str_contains($combined, 'classification'))) {
                $mapping['beneficiary_type'] = $colLetter;
            } elseif (! $isSpes && ! $isGip && (str_contains($combined, 'occupation') || str_contains($combined, 'job') || str_contains($combined, 'work') || str_contains($combined, 'hanapbuhay'))) {
                $mapping['occupation'] = $colLetter;
            } elseif (str_contains($combined, 'sex') || str_contains($combined, 'gender') || str_contains($combined, 'kasarian')) {
                $mapping['sex'] = $colLetter;
            } elseif (str_contains($combined, 'civil status') || str_contains($combined, 'marital status')) {
                $mapping['civil_status'] = $colLetter;
            } elseif (! $isSpes && ! $isGip && (str_contains($combined, 'average monthly income') || str_contains($combined, 'monthly income') || str_contains($combined, 'average income') || str_contains($combined, 'income') || str_contains($combined, 'salary'))) {
                $mapping['average_monthly_income'] = $colLetter;
            } elseif (str_contains($combined, 'address') || str_contains($combined, 'purok') || str_contains($combined, 'sitio') || str_contains($combined, 'tirahan')) {
                $mapping['address'] = $colLetter;
            } elseif (in_array($combined, ['no', 'no.', '#', 'seq', 'seq.', 'item', 'item no', 'item no.'], true) || preg_match('/^no\.?\s*$/i', $combined)) {
                $mapping['no'] = $colLetter;
            }
        }

        return $mapping;
    }

    /**
     * Extract DOLE Annex D metadata (Regional Office, Province, Municipality,
     * Nature of Project, Annex D banner) from the rows above the table header.
     *
     * @return array{
     *     is_annex_d: bool,
     *     nature_of_project: ?string,
     *     regional_office: ?string,
     *     province: ?string,
     *     municipality: ?string
     * }
     */
    public function extractAnnexDMetadata($worksheet, ?int $headerRow = null): array
    {
        $maxRow = $headerRow !== null ? max(1, min($headerRow - 1, 20)) : 15;
        $meta = [
            'is_annex_d' => false,
            'nature_of_project' => null,
            'regional_office' => null,
            'province' => null,
            'municipality' => null,
        ];

        for ($r = 1; $r <= $maxRow; $r++) {
            $nonEmpty = [];
            for ($c = 1; $c <= 10; $c++) {
                $colLetter = Coordinate::stringFromColumnIndex($c);
                $val = trim((string) $worksheet->getCell($colLetter.$r)->getValue());
                if ($val !== '') {
                    $nonEmpty[] = $val;
                }
            }

            if (empty($nonEmpty)) {
                continue;
            }

            $label = strtolower($nonEmpty[0]);
            $value = $nonEmpty[1] ?? null;

            if (str_contains($label, 'annex d') || str_contains($label, 'profile of tupad')) {
                $meta['is_annex_d'] = true;
            } elseif (str_starts_with($label, 'nature of project')) {
                $meta['nature_of_project'] = $value ?: $this->extractColonValue($nonEmpty[0]);
            } elseif (str_starts_with($label, 'dole regional office') || str_starts_with($label, 'regional office')) {
                $meta['regional_office'] = $value ?: $this->extractColonValue($nonEmpty[0]);
            } elseif (str_starts_with($label, 'province')) {
                $rawProv = $value ?: $this->extractColonValue($nonEmpty[0]);
                $meta['province'] = $rawProv ? ucwords(strtolower($rawProv)) : null;
            } elseif (str_starts_with($label, 'municipality') || str_starts_with($label, 'city/municipality') || str_starts_with($label, 'city / municipality')) {
                $rawMuni = $value ?: $this->extractColonValue($nonEmpty[0]);
                $meta['municipality'] = $rawMuni ? (Beneficiary::canonicalMunicipality($rawMuni) ?? $this->normalizeMunicipality($rawMuni)) : null;
            }
        }

        return $meta;
    }

    protected function extractColonValue(string $text): ?string
    {
        if (! str_contains($text, ':')) {
            return null;
        }
        [, $after] = explode(':', $text, 2);
        $after = trim($after);

        return $after !== '' ? $after : null;
    }

    /**
     * Strictly validate that an uploaded TUPAD masterlist follows the client's
     * official DOLE Annex D format (separated Name columns + Birthdate + Location + Sex)
     * and does not rely on a single combined Full Name column.
     *
     * @param  array<string, string>  $columnMap
     * @return array{
     *     valid: bool,
     *     missing_fields: list<string>,
     *     has_combined_full_name: bool,
     *     detected_required: array<string, string>,
     *     detected_optional: array<string, string>,
     *     message: ?string
     * }
     */
    public function validateTupadFormat(?int $headerRow, array $columnMap, string $programCode = 'TUPAD'): array
    {
        if (strtoupper($programCode) !== 'TUPAD') {
            return [
                'valid' => true,
                'missing_fields' => [],
                'has_combined_full_name' => false,
                'detected_required' => [],
                'detected_optional' => [],
                'message' => null,
            ];
        }

        // Core required columns based on the client's official DOLE TUPAD Annex D format
        $requiredFields = [
            'first_name' => 'First Name',
            'middle_name' => 'Middle Name',
            'last_name' => 'Last Name',
            'suffix' => 'Extension',
            'date_of_birth' => 'Birthdate',
            'barangay' => 'Barangay',
            'municipality' => 'City/Municipality',
            'sex' => 'Sex',
        ];

        $optionalAnnexDFields = [
            'province' => 'Province',
            'district' => 'District',
            'government_id_type' => 'Type of ID',
            'government_id_number' => 'ID Number',
            'contact_number' => 'Contact No.',
            'epayment_account_no' => 'E-payment Account',
            'beneficiary_type' => 'Type of Beneficiary',
            'occupation' => 'Occupation',
            'civil_status' => 'Civil Status',
            'average_monthly_income' => 'Average Monthly Income',
            'dependent_name' => 'Dependent',
            'interested_in_employment' => 'Employment Interest',
            'skills_training_needed' => 'Skills Training',
        ];

        $detectedRequired = [];
        $missingFields = [];

        foreach ($requiredFields as $key => $label) {
            if (! empty($columnMap[$key])) {
                $detectedRequired[$label] = $columnMap[$key];
            } else {
                $missingFields[] = $label;
            }
        }

        $detectedOptional = [];
        foreach ($optionalAnnexDFields as $key => $label) {
            if (! empty($columnMap[$key])) {
                $detectedOptional[$label] = $columnMap[$key];
            }
        }

        $hasCombinedFullName = ! empty($columnMap['full_name'])
            && (empty($columnMap['last_name']) || empty($columnMap['first_name']));

        if ($headerRow === null) {
            return [
                'valid' => false,
                'missing_fields' => array_values($requiredFields),
                'has_combined_full_name' => $hasCombinedFullName,
                'detected_required' => [],
                'detected_optional' => [],
                'message' => 'Upload Failed: The uploaded file does not follow the required DOLE TUPAD Annex D format. No valid TUPAD table header was found. Please use the official TUPAD Annex D template with separated name, birthdate, location, and sex columns.',
            ];
        }

        if (! empty($missingFields)) {
            $missingList = implode(', ', $missingFields);

            if ($hasCombinedFullName) {
                $message = "Upload Failed: The uploaded file does not follow the required DOLE TUPAD Annex D format. Combined 'Full Name' columns are not allowed — names must be separated into First Name, Middle Name, Last Name, and Extension columns. Missing required field(s): {$missingList}. Please use the official TUPAD template.";
            } else {
                $message = "Upload Failed: The uploaded file does not follow the required DOLE TUPAD Annex D format. Missing required field(s): {$missingList}. Please use the official TUPAD Annex D template.";
            }

            return [
                'valid' => false,
                'missing_fields' => $missingFields,
                'has_combined_full_name' => $hasCombinedFullName,
                'detected_required' => $detectedRequired,
                'detected_optional' => $detectedOptional,
                'message' => $message,
            ];
        }

        return [
            'valid' => true,
            'missing_fields' => [],
            'has_combined_full_name' => false,
            'detected_required' => $detectedRequired,
            'detected_optional' => $detectedOptional,
            'message' => null,
        ];
    }

    /**
     * Read and validate actual row content (names, birthdates, sex, civil status,
     * location) based on the client's DOLE Annex D format, stopping cleanly at
     * footer/signatory rows and returning a sample preview + any row issues.
     *
     * @param  array<string, string>  $columnMap
     * @param  array<string, mixed>  $sheetMetadata
     * @return array{
     *     content_valid: bool,
     *     total_rows_found: int,
     *     valid_rows: int,
     *     invalid_rows: int,
     *     detected_end_row: int,
     *     sample_rows: list<array<string, mixed>>,
     *     content_issues: list<array{row: int, name: string, reason: string}>,
     *     message: ?string
     * }
     */
    public function validateAndPreviewContent($worksheet, array $columnMap, int $startRow, ?int $endRow = null, string $programCode = 'TUPAD', array $sheetMetadata = [], bool $collectAllRows = false): array
    {
        $highestRow = (int) $worksheet->getHighestRow();
        $lastRow = ($endRow !== null && $endRow > 0 && $endRow <= $highestRow) ? $endRow : $highestRow;
        $isTupad = strtoupper($programCode) === 'TUPAD';

        $noCol = $columnMap['no'] ?? 'A';
        $lastNameCol = $columnMap['last_name'] ?? 'D';
        $firstNameCol = $columnMap['first_name'] ?? 'B';
        $middleNameCol = $columnMap['middle_name'] ?? 'C';
        $suffixCol = $columnMap['suffix'] ?? 'E';
        $fullNameCol = $columnMap['full_name'] ?? null;
        $dobCol = $columnMap['date_of_birth'] ?? 'F';
        $brgyCol = $columnMap['barangay'] ?? 'G';
        $muniCol = $columnMap['municipality'] ?? 'H';
        $sexCol = $columnMap['sex'] ?? 'Q';
        $civilCol = $columnMap['civil_status'] ?? null;
        $idTypeCol = $columnMap['government_id_type'] ?? null;
        $idNumCol = $columnMap['government_id_number'] ?? null;
        $contactCol = $columnMap['contact_number'] ?? null;
        $dependentCol = $columnMap['dependent_name'] ?? null;

        $totalFound = 0;
        $validRows = 0;
        $invalidRows = 0;
        $consecutiveEmpty = 0;
        $detectedEndRow = $startRow;
        $sampleRows = [];
        $contentIssues = [];
        $rowSignatures = [];
        $previewRows = [];
        $previewRowsTruncated = false;
        $maxPreviewRows = 2000;

        for ($r = $startRow; $r <= $lastRow; $r++) {
            $noVal = $this->cleanValue($worksheet->getCell($noCol.$r)->getValue());
            $lastName = $this->cleanValue($worksheet->getCell($lastNameCol.$r)->getValue());
            $firstName = $this->cleanValue($worksheet->getCell($firstNameCol.$r)->getValue());
            $fullName = $fullNameCol ? $this->cleanValue($worksheet->getCell($fullNameCol.$r)->getValue()) : null;

            if ($this->isFooterOrLegendRow($noVal, $lastName, $firstName, $worksheet, $r)) {
                break;
            }

            if ($this->isHeaderRow($lastName, $firstName)) {
                continue;
            }

            if (empty($lastName) && empty($firstName) && empty($fullName)) {
                $consecutiveEmpty++;
                if ($consecutiveEmpty >= 4) {
                    break;
                }

                continue;
            }

            $consecutiveEmpty = 0;
            $totalFound++;
            $detectedEndRow = $r;

            $rowIssues = [];
            if ($isTupad && (empty($firstName) || empty($lastName))) {
                $rowIssues[] = 'Missing First Name or Last Name';
            }

            $rawDob = $worksheet->getCell($dobCol.$r)->getValue();
            $dob = self::parseFlexibleDate($rawDob);
            if (! $dob) {
                $displayDob = trim((string) ($rawDob ?? ''));
                $rowIssues[] = 'Invalid/missing Birthdate'.($displayDob !== '' ? " ('{$displayDob}')" : '');
            }

            $rawSex = $this->cleanValue($worksheet->getCell($sexCol.$r)->getValue());
            $normalizedSex = null;
            if ($rawSex !== null) {
                $sexUpper = strtoupper($rawSex);
                if (in_array($sexUpper, ['M', 'MALE'], true)) {
                    $normalizedSex = 'Male';
                } elseif (in_array($sexUpper, ['F', 'FEMALE'], true)) {
                    $normalizedSex = 'Female';
                } elseif ($isTupad) {
                    $rowIssues[] = "Unrecognized Sex value ('{$rawSex}')";
                }
            }

            $rawCivil = $civilCol ? $this->cleanValue($worksheet->getCell($civilCol.$r)->getValue()) : null;
            $normalizedCivil = self::normalizeAnnexDCivilStatus($rawCivil);

            $middleName = $this->cleanValue($worksheet->getCell($middleNameCol.$r)->getValue());
            $suffix = $this->cleanValue($worksheet->getCell($suffixCol.$r)->getValue());
            $brgy = $this->cleanValue($worksheet->getCell($brgyCol.$r)->getValue()) ?? '—';
            $rawMuni = $this->cleanValue($worksheet->getCell($muniCol.$r)->getValue()) ?? ($sheetMetadata['municipality'] ?? '—');
            $muni = $rawMuni !== '—' ? (Beneficiary::canonicalMunicipality($rawMuni) ?? $this->normalizeMunicipality($rawMuni)) : '—';

            if ($collectAllRows) {
                if (count($previewRows) < $maxPreviewRows) {
                    $previewRows[] = [
                        'row' => $r,
                        'no' => $noVal ?? '',
                        'last_name' => $lastName ?? ($fullName ?? ''),
                        'first_name' => $firstName ?? '',
                        'middle_name' => $middleName ?? '',
                        'extension' => $suffix ?? '',
                        'birthdate' => $dob ? $dob->format('Y-m-d') : trim((string) ($rawDob ?? '')),
                        'sex' => $normalizedSex ?? ($rawSex ?? ''),
                        'civil_status' => $normalizedCivil ?? ($rawCivil ?? ''),
                        'barangay' => $brgy === '—' ? '' : $brgy,
                        'municipality' => $muni === '—' ? '' : $muni,
                        'id_type' => $idTypeCol ? ($this->cleanValue($worksheet->getCell($idTypeCol.$r)->getValue()) ?? '') : '',
                        'id_number' => $idNumCol ? ($this->cleanValue($worksheet->getCell($idNumCol.$r)->getValue()) ?? '') : '',
                        'contact' => $contactCol ? ($this->cleanValue($worksheet->getCell($contactCol.$r)->getValue()) ?? '') : '',
                        'dependent' => $dependentCol ? ($this->cleanValue($worksheet->getCell($dependentCol.$r)->getValue()) ?? '') : '',
                        'status' => empty($rowIssues) ? 'valid' : 'invalid',
                        'issue' => empty($rowIssues) ? null : implode('; ', $rowIssues),
                    ];
                } else {
                    $previewRowsTruncated = true;
                }
            }

            if (! empty($rowIssues)) {
                $invalidRows++;
                if (count($contentIssues) < 10) {
                    $displayName = trim(($lastName ?? '').', '.($firstName ?? ''), ', ');
                    $contentIssues[] = [
                        'row' => $r,
                        'name' => $displayName !== '' ? $displayName : "Row {$r}",
                        'reason' => implode('; ', $rowIssues),
                    ];
                }

                continue;
            }

            $validRows++;

            $rowSignatures[] = implode('|', [
                mb_strtolower(trim((string) ($lastName ?? ''))),
                mb_strtolower(trim((string) ($firstName ?? ''))),
                mb_strtolower(trim((string) ($middleName ?? ''))),
                mb_strtolower(trim((string) ($suffix ?? ''))),
                $dob->format('Y-m-d'),
                mb_strtolower(trim((string) ($brgy === '—' ? '' : $brgy))),
                mb_strtolower(trim((string) ($muni === '—' ? '' : $muni))),
                mb_strtolower(trim((string) ($normalizedSex ?? ''))),
            ]);

            if (count($sampleRows) < 3) {
                $sampleRows[] = [
                    'row' => $r,
                    'full_name' => ($firstName && $lastName)
                        ? Beneficiary::buildFullName($firstName, $middleName, $lastName, $suffix)
                        : ($fullName ?? ''),
                    'birthdate' => $dob->format('Y-m-d'),
                    'sex' => $normalizedSex ?? 'Male',
                    'civil_status' => $normalizedCivil ?? 'N/A',
                    'location' => trim("{$brgy}, {$muni}", ', '),
                ];
            }
        }

        sort($rowSignatures);
        $contentHash = ! empty($rowSignatures) ? hash('sha256', implode("\n", $rowSignatures)) : null;

        if ($isTupad && $totalFound === 0) {
            return [
                'content_valid' => false,
                'total_rows_found' => 0,
                'valid_rows' => 0,
                'invalid_rows' => 0,
                'detected_end_row' => $startRow,
                'sample_rows' => [],
                'content_issues' => [],
                'preview_rows' => $previewRows,
                'preview_rows_truncated' => $previewRowsTruncated,
                'content_hash' => null,
                'message' => 'Upload Failed: The file matches the TUPAD Annex D header format, but contains no beneficiary records to import.',
            ];
        }

        if ($isTupad && $validRows === 0 && $invalidRows > 0) {
            $firstIssue = $contentIssues[0] ?? null;
            $hint = $firstIssue ? " Example (Row {$firstIssue['row']}): {$firstIssue['reason']}." : '';

            return [
                'content_valid' => false,
                'total_rows_found' => $totalFound,
                'valid_rows' => 0,
                'invalid_rows' => $invalidRows,
                'detected_end_row' => max($startRow, $detectedEndRow),
                'sample_rows' => [],
                'content_issues' => $contentIssues,
                'preview_rows' => $previewRows,
                'preview_rows_truncated' => $previewRowsTruncated,
                'content_hash' => null,
                'message' => "Upload Failed: None of the {$totalFound} row(s) contain valid TUPAD beneficiary data.{$hint} Please verify the file content follows the official DOLE Annex D format.",
            ];
        }

        return [
            'content_valid' => true,
            'total_rows_found' => $totalFound,
            'valid_rows' => $validRows,
            'invalid_rows' => $invalidRows,
            'detected_end_row' => max($startRow, $detectedEndRow),
            'sample_rows' => $sampleRows,
            'content_issues' => $contentIssues,
            'preview_rows' => $previewRows,
            'preview_rows_truncated' => $previewRowsTruncated,
            'content_hash' => $contentHash,
            'message' => null,
        ];
    }

    /**
     * Extract a raw preview of non-empty rows from a worksheet (used when Annex D headers are missing so the user can still inspect the file).
     *
     * @return array{columns: array<int, string>, rows: array<int, array{row: int, cells: array<string, string>}>}
     */
    public function extractRawSheetPreview($worksheet, int $maxRows = 60): array
    {
        $highestRow = min((int) $worksheet->getHighestRow(), 250);
        $highestColIndex = min(Coordinate::columnIndexFromString($worksheet->getHighestColumn()), 26);

        $usedCols = [];
        $rows = [];

        for ($r = 1; $r <= $highestRow && count($rows) < $maxRows; $r++) {
            $cells = [];
            $hasAny = false;
            for ($c = 1; $c <= $highestColIndex; $c++) {
                $col = Coordinate::stringFromColumnIndex($c);
                $raw = $worksheet->getCell($col.$r)->getValue();
                $val = is_scalar($raw) ? trim((string) $raw) : '';
                if ($val !== '') {
                    $hasAny = true;
                    $cells[$col] = $val;
                    $usedCols[$c] = $col;
                }
            }

            if ($hasAny) {
                $rows[] = [
                    'row' => $r,
                    'cells' => $cells,
                ];
            }
        }

        ksort($usedCols);

        return [
            'columns' => array_values($usedCols),
            'rows' => $rows,
        ];
    }

    /**
     * Detect whether an identical file (by raw SHA-256 hash, normalized spreadsheet beneficiary content hash,
     * or case-insensitive original filename) was already successfully imported earlier.
     *
     * @return array{log: ImportLog, match_reason: string}|null
     */
    public function findDuplicateImport(string $filePath, string $originalFilename, ?string $contentHash = null): ?array
    {
        // If no active beneficiaries exist in the masterlist (e.g. cleared/deleted), allow re-importing any file.
        if (Beneficiary::count() === 0) {
            return null;
        }

        $fileHash = is_readable($filePath) ? (hash_file('sha256', $filePath) ?: null) : null;
        $trimmedName = trim($originalFilename);
        $lowerName = mb_strtolower($trimmedName);

        $contentMatch = null;
        if ($fileHash || $contentHash) {
            $contentCandidates = ImportLog::with('user')
                ->where('status', 'completed')
                ->where('imported_rows', '>', 0)
                ->where(function ($query) use ($fileHash, $contentHash) {
                    if ($fileHash) {
                        $query->orWhere('file_hash', $fileHash);
                    }
                    if ($contentHash) {
                        $query->orWhere('content_hash', $contentHash);
                    }
                })
                ->latest()
                ->get();

            $contentMatch = $contentCandidates->first(fn (ImportLog $log) => $this->isImportLogStillActive($log));
        }

        $nameMatch = null;
        if ($lowerName !== '') {
            $nameCandidates = ImportLog::with('user')
                ->where('status', 'completed')
                ->where('imported_rows', '>', 0)
                ->where(function ($query) use ($lowerName) {
                    $query->whereRaw('LOWER(original_filename) = ?', [$lowerName])
                        ->orWhereRaw('LOWER(filename) = ?', [$lowerName])
                        ->orWhereRaw('LOWER(filename) LIKE ?', ['%\_'.$lowerName]);
                })
                ->latest()
                ->get();

            $nameMatch = $nameCandidates->first(fn (ImportLog $log) => $this->isImportLogStillActive($log));
        }

        if ($contentMatch && $nameMatch) {
            return [
                'log' => $contentMatch,
                'match_reason' => 'identical file content and same filename',
            ];
        }

        if ($contentMatch) {
            return [
                'log' => $contentMatch,
                'match_reason' => 'identical file content',
            ];
        }

        if ($nameMatch) {
            return [
                'log' => $nameMatch,
                'match_reason' => 'same filename',
            ];
        }

        return null;
    }

    /**
     * Determine whether an import log still has active data in the system.
     * If its project was deleted or all of its beneficiaries were deleted/archived,
     * the import is considered cleared and the file may be re-imported.
     */
    protected function isImportLogStillActive(ImportLog $log): bool
    {
        if ($log->project_id !== null) {
            if (! Project::whereKey($log->project_id)->exists()) {
                return false;
            }

            return BeneficiaryProgram::forActiveBeneficiaries()
                ->where('project_id', $log->project_id)
                ->exists();
        }

        if ($log->created_at === null) {
            return Beneficiary::exists();
        }

        $windowStart = $log->created_at->copy()->subSeconds(2);
        $windowEnd = ($log->updated_at ?? $log->created_at)->copy()->addSeconds(2);

        return Beneficiary::whereBetween('created_at', [$windowStart, $windowEnd])->exists();
    }

    /**
     * Standardize municipality name against Bukidnon list (case-insensitive).
     */
    protected function normalizeMunicipality(string $muni): string
    {
        $muniTrim = trim($muni);
        $known = [
            'Baungon', 'Cabanglasan', 'Damulog', 'Dangcagan', 'Don Carlos',
            'Impasugong', 'Kadingilan', 'Kibawe', 'Kitaotao', 'Lantapan',
            'Libona', 'Malaybalay City', 'Maramag', 'Manolo Fortich',
            'Pangantucan', 'Quezon', 'San Fernando', 'Sumilao',
            'Talakag', 'Valencia City',
        ];

        foreach ($known as $k) {
            if (strcasecmp($k, $muniTrim) === 0 || strcasecmp(str_replace(' City', '', $k), str_replace(' City', '', $muniTrim)) === 0) {
                return $k;
            }
        }

        return ucwords(strtolower($muniTrim));
    }

    /**
     * Normalize DOLE Annex D civil status codes (S, M, W, SP, D) and full words.
     */
    public static function normalizeAnnexDCivilStatus(?string $val): ?string
    {
        if (! $val) {
            return null;
        }
        $trimmed = trim($val);
        if ($trimmed === '') {
            return null;
        }
        $upper = strtoupper($trimmed);

        return match ($upper) {
            'S', 'SINGLE', 'SOLO' => 'Single',
            'M', 'MARRIED' => 'Married',
            'W', 'WIDOW', 'WIDOWED' => 'Widowed',
            'SP', 'SEP', 'SEPARATED', 'ANNULLED' => 'Separated',
            'D', 'DIVORCED' => 'Divorced',
            default => ucwords(strtolower($trimmed)),
        };
    }

    /**
     * Normalize civil status to standard casing.
     */
    protected function normalizeCivilStatus(?string $val): ?string
    {
        return self::normalizeAnnexDCivilStatus($val);
    }

    /**
     * Normalize Government ID Type to standard options.
     */
    protected function normalizeGovIdType(?string $val): ?string
    {
        if (! $val) {
            return null;
        }
        $trimmed = trim($val);
        $upper = strtoupper($trimmed);

        if (str_contains($upper, 'PHILSYS') || str_contains($upper, 'NATIONAL ID')) {
            return 'PhilSys ID';
        }
        if (str_contains($upper, 'UMID')) {
            return 'UMID';
        }
        if (str_contains($upper, 'SSS')) {
            return 'SSS ID';
        }
        if (str_contains($upper, 'GSIS')) {
            return 'GSIS ID';
        }
        if (str_contains($upper, 'TIN')) {
            return 'TIN Card';
        }
        if (str_contains($upper, 'PAG-IBIG') || str_contains($upper, 'PAGIBIG') || str_contains($upper, 'HDMF')) {
            return 'Pag-IBIG ID';
        }
        if (str_contains($upper, 'PHILHEALTH')) {
            return 'PhilHealth ID';
        }
        if (str_contains($upper, 'VOTER')) {
            return "Voter's ID";
        }
        if (str_contains($upper, 'DRIVER')) {
            return "Driver's License";
        }
        if (str_contains($upper, 'PASSPORT')) {
            return 'Passport';
        }
        if (str_contains($upper, 'SENIOR')) {
            return 'Senior Citizen ID';
        }
        if (str_contains($upper, 'PWD')) {
            return 'PWD ID';
        }
        if (str_contains($upper, 'POSTAL')) {
            return 'Postal ID';
        }
        if (str_contains($upper, 'BARANGAY') || str_contains($upper, 'BRGY')) {
            return 'Barangay ID';
        }
        if (str_contains($upper, 'PRC')) {
            return 'PRC ID';
        }
        if (str_contains($upper, 'OWWA')) {
            return 'OWWA ID';
        }
        if (str_contains($upper, 'SOLO PARENT')) {
            return 'Solo Parent ID';
        }
        if (str_contains($upper, 'NBI')) {
            return 'NBI Clearance';
        }
        if (str_contains($upper, 'POLICE')) {
            return 'Police Clearance';
        }
        if (str_contains($upper, 'STUDENT') || str_contains($upper, 'SCHOOL')) {
            return 'Student ID';
        }

        return ucwords(strtolower($trimmed));
    }

    /**
     * Clean and preserve exact ID Number string formatting.
     */
    protected function cleanIdNumber(mixed $val): ?string
    {
        if ($val === null) {
            return null;
        }
        $str = trim((string) $val);
        if ($str === '') {
            return null;
        }
        $upper = strtoupper($str);
        if (in_array($upper, ['N/A', 'N / A', 'NA', 'NONE', '-', 'NULL', 'N.A.', 'NOT APPLICABLE', '0', '0000', '00000'])) {
            return null;
        }

        return $str;
    }

    /**
     * Normalize Contact Number: format 10-digit 9xxxxxxxxx to 09xxxxxxxxx or preserve N/A.
     */
    protected function normalizeContactNumber(mixed $val): ?string
    {
        if ($val === null) {
            return 'N/A';
        }
        $str = trim((string) $val);
        if ($str === '') {
            return 'N/A';
        }
        $upper = strtoupper($str);
        if (in_array($upper, ['N/A', 'N / A', 'NA', 'NONE', '-', 'NULL', 'N.A.', 'NOT APPLICABLE'])) {
            return 'N/A';
        }

        $digits = preg_replace('/[^0-9]/', '', $str);
        if (strlen($digits) === 10 && str_starts_with($digits, '9')) {
            return '0'.$digits;
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '09')) {
            return $digits;
        }
        if (strlen($digits) === 12 && str_starts_with($digits, '639')) {
            return '0'.substr($digits, 2);
        }
        if (strlen($digits) === 13 && str_starts_with($digits, '0639')) {
            return '0'.substr($digits, 3);
        }

        return $str;
    }

    /**
     * Normalize Beneficiary Sector Type.
     */
    protected function normalizeBeneficiaryType(?string $val): ?string
    {
        if (! $val) {
            return null;
        }
        $trimmed = trim($val);
        $upper = strtoupper($trimmed);

        if (str_contains($upper, 'INDIGENOUS') || $upper === 'IP') {
            return 'Indigenous People';
        }
        if (str_contains($upper, 'SELF-EMPLOYED') || str_contains($upper, 'SELF EMPLOYED')) {
            return 'Self-Employed';
        }
        if (str_contains($upper, 'UNDEREMPLOYED')) {
            return 'Underemployed';
        }
        if (str_contains($upper, 'DISPLACED') || str_contains($upper, 'UNEMPLOYED')) {
            return 'Displaced Worker';
        }
        if (str_contains($upper, 'SEASONAL')) {
            return 'Seasonal Worker';
        }
        if (str_contains($upper, 'SOLO PARENT')) {
            return 'Solo Parent';
        }
        if (str_contains($upper, 'DISABILITY') || $upper === 'PWD') {
            return 'PWD';
        }
        if (str_contains($upper, 'SENIOR')) {
            return 'Senior Citizen';
        }
        if (str_contains($upper, 'OFW')) {
            return 'Returning OFW';
        }
        if (str_contains($upper, 'FARMER') || str_contains($upper, 'FISHER')) {
            return 'Farmer / Fisherfolk';
        }
        if (str_contains($upper, 'STUDENT') || str_contains($upper, 'YOUTH')) {
            return 'Youth / Student';
        }

        return ucwords(strtolower($trimmed));
    }

    /**
     * Normalize Relationship to Dependent.
     */
    protected function normalizeRelationship(?string $val): ?string
    {
        if (! $val) {
            return null;
        }
        $trimmed = trim($val);
        $upper = strtoupper($trimmed);

        return match ($upper) {
            'WIFE' => 'Wife',
            'HUSBAND' => 'Husband',
            'SPOUSE' => 'Spouse',
            'SON' => 'Son',
            'DAUGHTER' => 'Daughter',
            'CHILD', 'CHILDREN' => 'Child',
            'MOTHER', 'MOM', 'NANAY' => 'Mother',
            'FATHER', 'DAD', 'TATAY' => 'Father',
            'PARENT', 'PARENTS' => 'Parent',
            'BROTHER' => 'Brother',
            'SISTER' => 'Sister',
            'SIBLING', 'SIBLINGS' => 'Sibling',
            'LIVE-IN PARTNER', 'LIVE IN PARTNER', 'PARTNER' => 'Live-in Partner',
            'GRANDCHILD', 'GRANDSON', 'GRANDDAUGHTER' => 'Grandchild',
            'OTHER' => 'Other',
            default => ucwords(strtolower($trimmed)),
        };
    }

    /**
     * Retrieve cell value using resolved mapping or fallback column letter.
     */
    protected function getMappedValue($worksheet, array $mapping, string $key, int $row, string $fallbackCol): mixed
    {
        $colLetter = $mapping[$key] ?? $fallbackCol;

        return $worksheet->getCell($colLetter.$row)->getValue();
    }

    /**
     * Check if row is a footer, legend, totals, or sign-off section at end of table.
     */
    protected function isFooterOrLegendRow(?string $no, ?string $lastName, ?string $firstName, $worksheet = null, ?int $row = null): bool
    {
        $texts = array_filter([$no, $lastName, $firstName]);

        // If worksheet and row are provided, scan columns A to Z for footer keywords
        if ($worksheet !== null && $row !== null) {
            for ($col = 1; $col <= 26; $col++) {
                $colLetter = Coordinate::stringFromColumnIndex($col);
                $cellVal = trim((string) $worksheet->getCell($colLetter.$row)->getValue());
                if (! empty($cellVal)) {
                    $texts[] = $cellVal;
                }
            }
        }

        $combined = strtolower(implode(' ', $texts));

        if (empty($combined)) {
            return false;
        }

        $keywords = [
            'total', 'total number', 'grand total', 'sub-total', 'sub total', 'total beneficiaries',
            'approved by', 'approved:', 'prepared by', 'prepared:', 'prepared and certified',
            'certified correct', 'certified true', 'certified by', 'noted by', 'note:', 'notes:', 'legend:',
            'tupad focal person', 'focal person', 'provincial director', 'regional director', 'field office',
            'signature', 'verified by', 'recommending approval', 'summary', 'birthdate:', 'civil status:', 'yyyy/mm/dd',
        ];

        foreach ($keywords as $kw) {
            if (str_contains($combined, $kw)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if row contains table header text (e.g. "Last Name", "First Name").
     */
    protected function isHeaderRow(?string $lastName, ?string $firstName): bool
    {
        $combined = strtolower(trim("{$lastName} {$firstName}"));
        if (empty($combined)) {
            return false;
        }

        $headerTerms = [
            'last name', 'first name', 'middle name', 'surname', 'given name',
            'name of beneficiary', 'beneficiary name', 'extension', 'suffix',
        ];

        foreach ($headerTerms as $term) {
            if (str_contains($combined, $term)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Clean and normalize raw cell values:
     * - Trims leading/trailing whitespace
     * - Converts literal strings "N/A", "N / A", "NA", "NONE", "-", "NULL", "N.A.", "NOT APPLICABLE" to null on ALL fields!
     */
    protected function cleanValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        if ($string === '') {
            return null;
        }

        $upper = strtoupper($string);
        if (in_array($upper, ['N/A', 'N / A', 'NA', 'NONE', '-', 'NULL', 'N.A.', 'NOT APPLICABLE'])) {
            return null;
        }

        // Strip non-breaking spaces and normalize
        $string = str_replace(["\xc2\xa0", "\u{00a0}"], ' ', $string);
        $string = preg_replace('/\s+/', ' ', $string);

        // Strip trailing and leading punctuation (placeholder dots/dashes become null)
        $cleaned = preg_replace('/[^\p{L}\p{N}]+$/u', '', $string);
        $cleaned = preg_replace('/^[^\p{L}\p{N}]+/u', '', $cleaned);
        $cleaned = trim($cleaned);

        return $cleaned !== '' ? $cleaned : null;
    }

    /**
     * Parse date of birth from Excel serial date, YYYY-MM-DD, YYYY/MM/DD,
     * DD/MM/YYYY, D/M/YYYY (used in DOLE client Annex D files), or MM/DD/YYYY.
     */
    public static function parseFlexibleDate(mixed $raw): ?Carbon
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        $rawStr = trim((string) $raw);
        if ($rawStr === '' || strcasecmp($rawStr, 'nan') === 0 || strcasecmp($rawStr, 'n/a') === 0) {
            return null;
        }

        // Excel numeric serial date (e.g. 36705 -> 2000-06-29)
        if (is_numeric($rawStr) && (float) $rawStr > 1000 && (float) $rawStr < 100000) {
            try {
                $dt = Carbon::instance(Date::excelToDateTimeObject((float) $rawStr))->startOfDay();
                if ($dt->year >= 1900 && ! $dt->isFuture()) {
                    return $dt;
                }
            } catch (\Throwable) {
                // fall through
            }
        }

        // Explicit YYYY-MM-DD or YYYY/MM/DD
        if (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $rawStr, $m)) {
            $y = (int) $m[1];
            $mo = (int) $m[2];
            $d = (int) $m[3];
            if ($y >= 1900 && checkdate($mo, $d, $y)) {
                $dt = Carbon::createFromDate($y, $mo, $d)->startOfDay();

                return ! $dt->isFuture() ? $dt : null;
            }

            return null;
        }

        // Explicit DD/MM/YYYY, D/M/YYYY, or MM/DD/YYYY (handles client rows like 20/11/1971, 14/3/2006)
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $rawStr, $m)) {
            $p1 = (int) $m[1];
            $p2 = (int) $m[2];
            $y = (int) $m[3];
            if ($y < 1900) {
                return null;
            }

            if ($p1 > 12 && checkdate($p2, $p1, $y)) {
                $dt = Carbon::createFromDate($y, $p2, $p1)->startOfDay();

                return ! $dt->isFuture() ? $dt : null;
            }

            if ($p2 > 12 && checkdate($p1, $p2, $y)) {
                $dt = Carbon::createFromDate($y, $p1, $p2)->startOfDay();

                return ! $dt->isFuture() ? $dt : null;
            }

            if (checkdate($p2, $p1, $y)) {
                $dt = Carbon::createFromDate($y, $p2, $p1)->startOfDay();

                return ! $dt->isFuture() ? $dt : null;
            }

            return null;
        }

        try {
            $dt = Carbon::parse($rawStr)->startOfDay();

            return ($dt->year >= 1900 && ! $dt->isFuture()) ? $dt : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Parse date of birth string, Excel serial date integer, or formatted string.
     */
    protected function parseDate(mixed $raw): ?Carbon
    {
        return self::parseFlexibleDate($raw);
    }

    /**
     * Create a memory-efficient spreadsheet reader restricted to the primary sheet and columns A–AD.
     */
    public function createSpreadsheetReader(string $realPath, string $ext, ?int $maxRow = null): IReader
    {
        $readerType = match ($ext) {
            'xlsx' => IOFactory::READER_XLSX,
            'xls' => IOFactory::READER_XLS,
            'csv' => IOFactory::READER_CSV,
            default => null,
        };

        $reader = $readerType
            ? IOFactory::createReader($readerType)
            : IOFactory::createReaderForFile($realPath);

        $reader->setReadDataOnly(true);
        $reader->setReadEmptyCells(false);

        if (method_exists($reader, 'listWorksheetNames') && method_exists($reader, 'setLoadSheetsOnly')) {
            try {
                $sheetNames = $reader->listWorksheetNames($realPath);
                if (is_array($sheetNames) && count($sheetNames) > 1 && ! empty($sheetNames[0])) {
                    $reader->setLoadSheetsOnly([$sheetNames[0]]);
                }
            } catch (\Throwable) {
                // Fall back to default sheet loading if metadata listing is unsupported.
            }
        }

        $rowCeiling = ($maxRow !== null && $maxRow > 0) ? max($maxRow + 5, 50) : null;
        $reader->setReadFilter(new class($rowCeiling) implements IReadFilter
        {
            public function __construct(private readonly ?int $maxRow) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                if ($this->maxRow !== null && $row > $this->maxRow) {
                    return false;
                }

                return strlen($columnAddress) === 1
                    || in_array($columnAddress, ['AA', 'AB', 'AC', 'AD'], true);
            }
        });

        return $reader;
    }
}
