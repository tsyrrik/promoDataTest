<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProcessStatus extends Model
{
    protected $table = 'process_status';

    protected $primaryKey = 'ps_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        'ps_id',
        'ps_name',
    ];

    public function reportProcesses(): HasMany
    {
        return $this->hasMany(ReportProcess::class, 'ps_id');
    }
}
