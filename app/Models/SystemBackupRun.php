<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;

class SystemBackupRun extends Model
{
    use HasUuid;

    protected $fillable = [
        'uuid',
        'backup_id',
        'scope',
        'storage_disk',
        'storage_path',
        'status',
        'size_bytes',
        'total_rows',
        'files_count',
        'payload_checksum',
        'duration_ms',
        'error_message',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'total_rows' => 'integer',
            'files_count' => 'integer',
            'duration_ms' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
