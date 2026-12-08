<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

class SpikeTenantDemoCommand extends Command
{
    protected $signature = 'spike:tenant-demo';

    protected $description = 'Alias of db:seed-demo';

    public function handle(): int
    {
        return $this->call('db:seed-demo');
    }
}
