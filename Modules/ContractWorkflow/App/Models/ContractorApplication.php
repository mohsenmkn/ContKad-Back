<?php

namespace Modules\ContractWorkflow\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Auth\App\Models\User;

class ContractorApplication extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'is_driver_owner' => 'boolean',
        'supplemental_insurance_accepted' => 'boolean',
        'supplemental_insurance_accepted_at' => 'datetime',
        'ceo_signed_at' => 'datetime',
        'cooperation_start' => 'date:Y-m-d',
        'cooperation_end' => 'date:Y-m-d',
        'transport_reviewed_at' => 'datetime',
        'safety_reviewed_at' => 'datetime',
        'safety_letter_date' => 'date:Y-m-d',
        'safety_checklist' => 'array',
    ];

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(ContractSite::class, 'site_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ContractorApplicationDocument::class, 'application_id');
    }

    public function trainings(): HasMany
    {
        return $this->hasMany(ContractorSafetyTraining::class, 'application_id');
    }
}
