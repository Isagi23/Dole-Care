<?php

namespace App\Jobs;

use App\Imports\BeneficiariesImport;
use App\Models\ImportLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class ProcessBeneficiaryImportJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(
        public readonly int $importLogId,
        public readonly string $filePath,
        public readonly string $originalFilename,
        public readonly ?string $fileHash,
        public readonly ?string $contentHash,
        public readonly string $programCode,
        public readonly ?int $startRow,
        public readonly ?int $endRow,
        public readonly ?int $projectId,
        public readonly int $availmentYear,
        public readonly ?int $userId
    ) {}

    public function handle(): void
    {
        $importLog = ImportLog::find($this->importLogId);
        if (! $importLog) {
            return;
        }

        if ($this->userId) {
            Auth::onceUsingId($this->userId);
        }

        try {
            $importer = new BeneficiariesImport(
                $this->programCode,
                $this->startRow,
                $this->endRow,
                $this->projectId,
                $this->availmentYear
            );

            $importer->import(
                $this->filePath,
                $this->originalFilename,
                $this->fileHash,
                null,
                $this->contentHash,
                $importLog
            );
        } catch (\Throwable $e) {
            Log::error('Queued beneficiary import failed', [
                'import_log_id' => $this->importLogId,
                'filename' => $this->originalFilename,
                'error' => $e->getMessage(),
            ]);

            $importLog->update([
                'status' => 'failed',
                'error_log' => [['row' => 0, 'error' => 'Background import failed. Check application logs for details.']],
            ]);
        }
    }
}
