<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommercialInquiry extends Model
{
    protected $fillable = [
        'contact_name', 'company_name', 'phone', 'email', 'message', 'ip_hash',
    ];
}
