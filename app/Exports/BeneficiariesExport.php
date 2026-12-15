<?php

namespace App\Exports;

use App\Http\Controllers\ExportController;
use App\Models\Beneficiary;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\BaseDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class BeneficiariesExport extends DefaultValueBinder implements FromQuery, ShouldAutoSize, WithCustomStartCell, WithCustomValueBinder, WithDrawings, WithHeadings, WithMapping, WithStyles, WithTitle
{
    /**
     * Number of columns in the official DOLE TUPAD Annex D table + Year - Project Name (A–Y).
     */
    private const TOTAL_COLUMNS = 25;

    /**
     * Height (in points) of Row 1, reserved for the centred DOLE seal.
     */
    private const LOGO_ROW_HEIGHT = 68;

    /**
     * Logo height in pixels (width is derived proportionally).
     */
    private const LOGO_HEIGHT = 54;

    protected int $rowNumber = 0;

    /**
     * @param  Builder<Beneficiary>  $query
     * @param  array{municipality?: ?string, barangay?: ?string, project_name?: ?string}  $metadata
     */
    public function __construct(
        protected Builder $query,
        protected array $metadata = [],
        protected bool $maskPii = false
    ) {}

    /**
     * @return Builder<Beneficiary>
     */
    public function query(): Builder
    {
        return $this->query
            ->with([
                'beneficiaryPrograms.program',
                'beneficiaryPrograms.tupadProfile',
                'beneficiaryPrograms.project',
                'duplicateFlags' => fn ($q) => $q->activeRecords(),
            ])
            ->orderBy('last_name', 'asc')
            ->orderBy('first_name', 'asc');
    }

    /**
     * Start the table sub-header row at A13 so Row 12 holds the Annex D group
     * headers ("NAME OF BENEFICIARY", "PROJECT LOCATION") and Rows 1–10 hold
     * the official DOLE Annex D title and project metadata block.
     */
    public function startCell(): string
    {
        return 'A13';
    }

    /**
     * Embed the official DOLE seal centred above the Annex D title block.
     */
    public function drawings(): BaseDrawing|array
    {
        $logoPath = public_path('dole-logo.png');

        if (! file_exists($logoPath)) {
            return [];
        }

        $anchorColumnIndex = intdiv(self::TOTAL_COLUMNS, 2);
        $anchorColumn = Coordinate::stringFromColumnIndex(max(1, $anchorColumnIndex));

        $drawing = new Drawing;
        $drawing->setName('DOLE Official Seal');
        $drawing->setDescription('Department of Labor and Employment Official Seal');
        $drawing->setPath($logoPath);
        $drawing->setResizeProportional(true);
        $drawing->setHeight(self::LOGO_HEIGHT);
        $drawing->setCoordinates($anchorColumn.'1');
        $drawing->setOffsetX(20);
        $drawing->setOffsetY(6);

        return $drawing;
    }

    /**
     * Preserve leading zeros (e.g. 09xxxxxxxxx), long numeric IDs, and neutralize
     * formula-injection prefixes (=, +, -, @) as explicit strings in Excel.
     */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value) && $value !== '') {
            $trimmed = trim($value);
            if (preg_match('/^[=+\-@\t\r]/', $trimmed) === 1 && ! is_numeric($trimmed)) {
                $cell->setValueExplicit("'".$trimmed, DataType::TYPE_STRING);

                return true;
            }
            if (preg_match('/^0\d+$/', $trimmed) || (is_numeric($trimmed) && strlen($trimmed) > 9)) {
                $cell->setValueExplicit($trimmed, DataType::TYPE_STRING);

                return true;
            }
        } elseif (is_numeric($value) && strlen((string) $value) > 9) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    /**
     * Row 13 column headings matching the official DOLE TUPAD Annex D format.
     *
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'NO.',
            'LAST NAME',
            'FIRST NAME',
            'MIDDLE NAME',
            'EXTENSION NAME',
            'BIRTHDATE (YYYY/MM/DD)',
            'BARANGAY',
            'CITY/MUNICIPALITY',
            'PROVINCE',
            'DISTRICT',
            'TYPE OF ID',
            'ID NO.',
            'CONTACT NO.',
            'E-PAYMENT / ACCOUNT NO.',
            'TYPE OF BENEFICIARY',
            'OCCUPATION',
            'SEX',
            'CIVIL STATUS',
            'AGE',
            'AVERAGE MONTHLY INCOME',
            'DEPENDENT',
            'RELATIONSHIP TO DEPENDENT',
            'INTERESTED IN WAGE EMPLOYMENT OR SELF-EMPLOYMENT?',
            'SKILLS TRAINING NEEDED',
            'YEAR - PROJECT NAME',
        ];
    }

    /**
     * Map each beneficiary record to official TUPAD Annex D columns in ALL CAPS.
     *
     * @param  Beneficiary  $beneficiary
     * @return list<int|string>
     */
    public function map($beneficiary): array
    {
        $this->rowNumber++;

        $tupadProgram = $beneficiary->beneficiaryPrograms
            ->first(fn ($bp) => strtoupper((string) $bp->program?->code) === 'TUPAD')
            ?? $beneficiary->beneficiaryPrograms->first();

        $profile = $tupadProgram?->tupadProfile;

        $barangay = $profile?->project_location_barangay ?: $beneficiary->barangay;
        $municipality = $profile?->project_location_municipality ?: $beneficiary->municipality;
        $province = $profile?->project_location_province ?: ($beneficiary->province ?: 'BUKIDNON');
        $district = $profile?->project_location_district ?: $beneficiary->district;

        $employmentInterest = 'NO';
        if ($profile?->interested_in_employment) {
            $detail = trim((string) ($profile->employment_interest_detail ?? ''));
            $employmentInterest = $detail !== '' ? 'YES - '.$this->upper($detail) : 'YES';
        }

        return [
            $this->rowNumber,
            $this->upper($beneficiary->last_name),
            $this->upper($beneficiary->first_name),
            $this->upper($beneficiary->middle_name),
            $this->upper($beneficiary->suffix),
            $beneficiary->date_of_birth ? $beneficiary->date_of_birth->format('Y/m/d') : '',
            $this->upper($barangay),
            $this->upper($municipality),
            $this->upper($province),
            $this->upper($district),
            $this->upper($beneficiary->government_id_type, 'N/A'),
            $this->maskPii
                ? ExportController::maskSensitiveValue($beneficiary->government_id_number)
                : $this->upper($beneficiary->government_id_number, 'N/A'),
            $this->maskPii
                ? ExportController::maskSensitiveValue($beneficiary->contact_number)
                : $this->upper($beneficiary->contact_number, 'N/A'),
            $this->maskPii
                ? ExportController::maskSensitiveValue($profile?->epayment_account_no)
                : $this->upper($profile?->epayment_account_no, 'N/A'),
            $this->upper($profile?->beneficiary_type),
            $this->upper($profile?->occupation),
            $this->upper($beneficiary->sex),
            $this->upper($beneficiary->civil_status),
            $beneficiary->age ?? '',
            $this->upper($profile?->average_monthly_income),
            $this->upper($profile?->dependent_name),
            $this->upper($profile?->dependent_relationship),
            $employmentInterest,
            $this->upper($profile?->skills_training_needed, 'N/A'),
            self::formatYearProjectLabel($beneficiary, true),
        ];
    }

    /**
     * Format a beneficiary's registered year and project name(s) (e.g., "2026 - TUPAD MALAYBALAY BATCH 1").
     */
    public static function formatYearProjectLabel(Beneficiary $beneficiary, bool $uppercase = true): string
    {
        $entries = [];

        $enrollments = $beneficiary->beneficiaryPrograms
            ->sortBy(fn ($bp) => [(int) ($bp->availment_year ?: ($bp->project?->year ?? 0)), (int) $bp->id]);

        foreach ($enrollments as $bp) {
            $year = $bp->availment_year ?: $bp->project?->year;
            $projectName = trim((string) ($bp->project?->name ?? ''));

            if ($year && $projectName !== '') {
                $label = "{$year} - {$projectName}";
            } elseif ($projectName !== '') {
                $label = $projectName;
            } elseif ($year) {
                $programCode = trim((string) ($bp->program?->code ?? ''));
                $label = $programCode !== '' ? "{$year} - {$programCode} (Unassigned)" : "{$year} - Unassigned";
            } else {
                continue;
            }

            if ($uppercase) {
                $label = mb_strtoupper($label, 'UTF-8');
            }

            $entries[$label] = true;
        }

        if (empty($entries)) {
            return 'N/A';
        }

        return implode('; ', array_keys($entries));
    }

    /**
     * Format the worksheet in the official DOLE TUPAD Annex D layout.
     *
     * @return array<int|string, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        $highestRow = $sheet->getHighestRow();
        $lastColumn = Coordinate::stringFromColumnIndex(self::TOTAL_COLUMNS); // "X"

        // Row 1: Official DOLE Seal spacer
        $sheet->mergeCells('A1:'.$lastColumn.'1');
        $sheet->getRowDimension(1)->setRowHeight(self::LOGO_ROW_HEIGHT);

        // Rows 2–4: Official Annex D Title Block
        $sheet->mergeCells('A2:'.$lastColumn.'2');
        $sheet->mergeCells('A3:'.$lastColumn.'3');
        $sheet->mergeCells('A4:'.$lastColumn.'4');

        $sheet->setCellValue('A2', 'ANNEX D');
        $sheet->setCellValue('A3', 'PROFILE OF TUPAD BENEFICIARIES');
        $sheet->setCellValue('A4', 'DEPARTMENT OF LABOR AND EMPLOYMENT — REGIONAL OFFICE NO. X (BUKIDNON FIELD OFFICE)');

        $sheet->getStyle('A2:'.$lastColumn.'4')->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);

        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => '1E293B']],
        ]);
        $sheet->getStyle('A3')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '1E3A8A']],
        ]);
        $sheet->getStyle('A4')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '475569']],
        ]);

        $sheet->getRowDimension(2)->setRowHeight(18);
        $sheet->getRowDimension(3)->setRowHeight(24);
        $sheet->getRowDimension(4)->setRowHeight(18);
        $sheet->getRowDimension(5)->setRowHeight(8);

        // Rows 6–10: Official TUPAD Project Metadata Block
        $projectLabel = $this->upper($this->metadata['project_name'] ?? null, 'TUPAD');
        $muniLabel = $this->upper($this->metadata['municipality'] ?? null, 'ALL MUNICIPALITIES');
        $brgyLabel = $this->upper($this->metadata['barangay'] ?? null, 'ALL BARANGAYS');

        $metaRows = [
            6 => ['NATURE OF PROJECT:', $projectLabel],
            7 => ['DOLE REGIONAL OFFICE:', '10'],
            8 => ['PROVINCE:', 'BUKIDNON'],
            9 => ['MUNICIPALITY:', $muniLabel],
            10 => ['BARANGAY:', $brgyLabel],
        ];

        foreach ($metaRows as $rowIdx => [$label, $value]) {
            $sheet->mergeCells("A{$rowIdx}:B{$rowIdx}");
            $sheet->mergeCells("C{$rowIdx}:H{$rowIdx}");
            $sheet->setCellValue("A{$rowIdx}", $label);
            $sheet->setCellValue("C{$rowIdx}", $value);
            $sheet->getStyle("A{$rowIdx}")->applyFromArray([
                'font' => ['bold' => true, 'size' => 9.5, 'color' => ['rgb' => '334155']],
            ]);
            $sheet->getStyle("C{$rowIdx}")->applyFromArray([
                'font' => ['bold' => true, 'size' => 9.5, 'color' => ['rgb' => '0F172A']],
            ]);
            $sheet->getRowDimension($rowIdx)->setRowHeight(17);
        }

        $sheet->getRowDimension(11)->setRowHeight(8);

        // Rows 12–13: Official 2-Row Annex D Merged Table Headers
        $headings = $this->headings();
        $singleMergedCols = [
            1 => 'A',
            6 => 'F',
            11 => 'K',
            12 => 'L',
            13 => 'M',
            14 => 'N',
            15 => 'O',
            16 => 'P',
            17 => 'Q',
            18 => 'R',
            19 => 'S',
            20 => 'T',
            21 => 'U',
            22 => 'V',
            23 => 'W',
            24 => 'X',
            25 => 'Y',
        ];

        foreach ($singleMergedCols as $colIdx => $colLetter) {
            $sheet->setCellValue($colLetter.'12', $headings[$colIdx - 1]);
            $sheet->mergeCells($colLetter.'12:'.$colLetter.'13');
        }

        $sheet->setCellValue('B12', 'NAME OF BENEFICIARY');
        $sheet->mergeCells('B12:E12');

        $sheet->setCellValue('G12', 'PROJECT LOCATION');
        $sheet->mergeCells('G12:J12');

        $sheet->getStyle('A12:'.$lastColumn.'13')->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size' => 9.5,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1E3A8A'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '93C5FD'],
                ],
            ],
        ]);

        $sheet->getRowDimension(12)->setRowHeight(24);
        $sheet->getRowDimension(13)->setRowHeight(24);

        // Data Rows Styling (Row 14+)
        if ($highestRow >= 14) {
            $sheet->getStyle('A14:A'.$highestRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('E14:F'.$highestRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('J14:J'.$highestRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('Q14:S'.$highestRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('W14:W'.$highestRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $sheet->getStyle('A14:'.$lastColumn.$highestRow)->applyFromArray([
                'font' => ['size' => 9.5, 'color' => ['rgb' => '0F172A']],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => 'CBD5E1'],
                    ],
                ],
            ]);
        }

        return [];
    }

    public function title(): string
    {
        return 'ANNEX D - TUPAD Beneficiaries';
    }

    protected function upper(?string $value, string $fallback = ''): string
    {
        $trimmed = trim((string) ($value ?? ''));

        if ($trimmed === '') {
            return $fallback;
        }

        return mb_strtoupper($trimmed, 'UTF-8');
    }
}
