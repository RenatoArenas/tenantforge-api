<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class AuditLog extends Model
{
    use CentralConnection, HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'actor_user_id',
        'impersonator_id',
        'tenant_id',
        'action',
        'payload',
        'request_id',
        'ip',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
