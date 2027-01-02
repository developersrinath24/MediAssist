<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class SyncRefunds extends BaseCommand
{
    protected $group = 'Payments';
    protected $name = 'refunds:sync';
    protected $description = 'Refresh outstanding Razorpay refunds without issuing another refund.';

    public function run(array $params)
    {
        $count = service('cancellations')->sync();
        CLI::write("Outstanding refunds: $count");

        return $count ? EXIT_ERROR : EXIT_SUCCESS;
    }
}
