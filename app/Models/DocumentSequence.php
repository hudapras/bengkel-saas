<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentSequence extends Model
{
    protected $fillable = [
        'tenant_id',
        'branch_id',
        'doc_type',
        'period',
        'last_sequence',
    ];
}
