<?php

namespace App\Models;

use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'program_id',
        'name',
        'implementation_type',
        'acp_partner_name',
        'description',
        'municipality',
        'target_beneficiaries',
        'year',
        'start_date',
        'end_date',
        'implementation_days',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target_beneficiaries' => 'integer',
            'year' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'implementation_days' => 'integer',
        ];
    }

    /**
     * Return explicitly recorded implementation days, or inclusive calendar days between start and end date.
     */
    public function effectiveImplementationDays(): ?int
    {
        if ($this->implementation_days !== null && $this->implementation_days > 0) {
            return (int) $this->implementation_days;
        }

        if ($this->start_date !== null && $this->end_date !== null) {
            $diff = (int) $this->start_date->copy()->startOfDay()->diffInDays($this->end_date->copy()->startOfDay(), false);
            if ($diff >= 0) {
                return $diff + 1;
            }
        }

        return null;
    }

    /**
     * Format the implementation duration for UI display (e.g., "10 Days of Implementation").
     */
    public function implementationDaysLabel(): ?string
    {
        $days = $this->effectiveImplementationDays();
        if ($days === null) {
            return null;
        }

        $unit = $days === 1 ? 'Day' : 'Days';

        return "{$days} {$unit} of Implementation";
    }

    /**
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * @return HasMany<BeneficiaryProgram, $this>
     */
    public function beneficiaryPrograms(): HasMany
    {
        return $this->hasMany(BeneficiaryProgram::class);
    }

    /**
     * @return HasMany<ImportLog, $this>
     */
    public function importLogs(): HasMany
    {
        return $this->hasMany(ImportLog::class);
    }

    /**
     * Resolve the latest completed ImportLog linked to this project (falling back to filename match for legacy imports).
     */
    public function resolveLatestImportLog(): ?ImportLog
    {
        $direct = $this->importLogs()
            ->where('status', 'completed')
            ->latest()
            ->first();

        if ($direct) {
            return $direct;
        }

        $normalizedProject = self::normalizeFileKey($this->name);
        if ($normalizedProject === '') {
            return null;
        }

        $candidates = ImportLog::query()
            ->where('status', 'completed')
            ->where('imported_rows', '>', 0)
            ->latest()
            ->limit(100)
            ->get();

        foreach ($candidates as $log) {
            $nameSource = $log->original_filename ?: preg_replace('/^\d+_/', '', (string) $log->filename);
            $withoutExt = (string) pathinfo((string) $nameSource, PATHINFO_FILENAME);
            if (self::normalizeFileKey($withoutExt) === $normalizedProject) {
                return $log;
            }
        }

        return null;
    }

    protected static function normalizeFileKey(?string $value): string
    {
        if (! $value) {
            return '';
        }

        $clean = str_replace('_', ' ', trim($value));
        $clean = preg_replace('/\s+/', ' ', $clean) ?? $clean;

        return mb_strtolower($clean);
    }
}
