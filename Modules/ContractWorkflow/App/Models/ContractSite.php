<?php

namespace Modules\ContractWorkflow\App\Models;

use Illuminate\Database\Eloquent\Model;

class ContractSite extends Model
{
    protected $fillable = ['name', 'contract_reference', 'project_name', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
