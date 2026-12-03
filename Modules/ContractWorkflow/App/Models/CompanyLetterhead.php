<?php

namespace Modules\ContractWorkflow\App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyLetterhead extends Model
{
    protected $fillable = [
        'company_name', 'brand_line', 'registration_number', 'address', 'phone', 'email', 'website', 'logo_path',
    ];
}
