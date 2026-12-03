<?php

namespace Modules\ContractWorkflow\App\Models;

use Illuminate\Database\Eloquent\Model;

class ContractSite extends Model
{
    protected $fillable = [
        'name', 'contract_reference', 'project_name', 'is_active', 'subject',
        'contract_number', 'start_date', 'end_date', 'vehicle_requests',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'vehicle_requests' => 'array',
    ];
}
