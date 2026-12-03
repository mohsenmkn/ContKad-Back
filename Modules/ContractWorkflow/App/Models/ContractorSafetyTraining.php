<?php

namespace Modules\ContractWorkflow\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractorSafetyTraining extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['training_date' => 'date:Y-m-d', 'passed' => 'boolean'];

    public function application(): BelongsTo
    {
        return $this->belongsTo(ContractorApplication::class, 'application_id');
    }
}
