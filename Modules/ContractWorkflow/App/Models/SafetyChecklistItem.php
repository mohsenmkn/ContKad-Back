<?php

namespace Modules\ContractWorkflow\App\Models;

use Illuminate\Database\Eloquent\Model;

class SafetyChecklistItem extends Model
{
    protected $fillable = ['vehicle_type', 'item_key', 'label', 'sort_order', 'is_active'];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];
}
