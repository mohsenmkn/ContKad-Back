<?php

namespace Modules\ContractWorkflow\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractorApplicationDocument extends Model
{
    protected $guarded = ['id'];

    public function application(): BelongsTo
    {
        return $this->belongsTo(ContractorApplication::class, 'application_id');
    }
}
