<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class ImpersonationLog extends Model
{
    use CentralConnection, HasUuids;

    protected $fillable = [
        'impersonator_id',
        'target_user_id',
        'tenant_id',
        'reason',
        'jti',
        'started_at',
        'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }
}
