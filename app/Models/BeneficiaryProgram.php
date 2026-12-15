<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class BeneficiaryProgram extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'beneficiary_id',
        'program_id',
        'project_id',
        'availment_year',
        'enrollment_type',
        'dilp_group_id',
        'internship_duration',
        'is_calamity_override',
        'calamity_remarks',
        'status',
        'remarks',
        'reviewed_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'availment_year' => 'integer',
            'is_calamity_override' => 'boolean',
        ];
    }

    /**
     * Scope to enrollments belonging to active (non-archived) beneficiaries.
     *
     * @param  Builder<BeneficiaryProgram>  $query
     */
    public function scopeForActiveBeneficiaries(Builder $query): void
    {
        $query->whereHas('beneficiary');
    }

    /**
     * @return BelongsTo<Beneficiary, $this>
     */
    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * @return BelongsTo<DilpGroup, $this>
     */
    public function dilpGroup(): BelongsTo
    {
        return $this->belongsTo(DilpGroup::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return HasOne<TupadProfile, $this>
     */
    public function tupadProfile(): HasOne
    {
        return $this->hasOne(TupadProfile::class);
    }
}
