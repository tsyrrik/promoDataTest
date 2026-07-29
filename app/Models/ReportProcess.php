<?php

namespace App\Models;

use App\Enums\ProcessStatusId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportProcess extends Model
{
    protected $table = 'report_process';

    protected $primaryKey = 'rp_id';

    public $timestamps = false;

    protected $fillable = [
        'rp_pid',
        'rp_start_datetime',
        'rp_exec_time',
        'ps_id',
        'rp_file_save_path',
    ];

    protected function casts(): array
    {
        return [
            'rp_start_datetime' => 'immutable_datetime',
            'rp_exec_time' => 'decimal:3',
            'ps_id' => ProcessStatusId::class,
        ];
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(ProcessStatus::class, 'ps_id');
    }

    public function isCompleted(): bool
    {
        return $this->ps_id === ProcessStatusId::Completed;
    }

    public function isFailed(): bool
    {
        return $this->ps_id === ProcessStatusId::Failed;
    }
}
