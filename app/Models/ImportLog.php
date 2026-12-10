<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportLog extends Model
{
    protected $fillable = [
        'user_id',
        'project_id',
        'filename',
        'original_filename',
        'file_hash',
        'content_hash',
        'total_rows',
        'imported_rows',
        'failed_rows',
        'error_log',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'error_log' => 'array',
            'total_rows' => 'integer',
            'imported_rows' => 'integer',
            'failed_rows' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Resolve the stored Excel/CSV path on disk if it still exists.
     */
    public function resolvedFilePath(): ?string
    {
        if (! $this->filename) {
            return null;
        }

        $safeName = basename($this->filename);
        $candidates = [
            storage_path('app/private/imports/'.$safeName),
            storage_path('app/imports/'.$safeName),
        ];

        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }
}
