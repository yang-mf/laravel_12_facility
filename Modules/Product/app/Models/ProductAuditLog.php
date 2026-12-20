<?php

declare(strict_types=1);

namespace Modules\Product\Models;

use Illuminate\Database\Eloquent\Model;

class ProductAuditLog extends Model
{
    public $timestamps = false;

    protected $table = 'product_audit_logs';

    protected $fillable = [
        'product_id',
        'store_id',
        'submitter_name',
        'auditor_name',
        'action',
        'reason',
        'snapshot_json',
        'created_at',
    ];

    protected $casts = [
        'snapshot_json' => 'array',
        'created_at' => 'datetime',
    ];
}
