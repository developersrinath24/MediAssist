<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class ReconcilePayments extends BaseCommand
{
    protected $group = 'Payments';
    protected $name = 'payments:reconcile';
    protected $description = 'Compare local payments against Razorpay test orders without changing records.';

    public function run(array $params)
    {
        $count = 0;
        foreach (service('payments')->mismatches() as $message) {
            CLI::write($message);
            $count++;
        }
        CLI::write("Payment discrepancies: $count");

        return $count ? EXIT_ERROR : EXIT_SUCCESS;
    }
}
