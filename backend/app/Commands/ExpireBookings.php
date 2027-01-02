<?php

namespace App\Commands;

use App\Services\BookingService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

final class ExpireBookings extends BaseCommand
{
    protected $group = 'Bookings';
    protected $name = 'bookings:expire';
    protected $description = 'Release unpaid consultation holds that have reached their UTC deadline.';

    public function run(array $params)
    {
        $service = new BookingService();
        $count = 0;
        do {
            $released = $service->expireDue();
            $count += $released;
        } while ($released === 100);
        CLI::write("Expired {$count} unpaid booking(s).");
        if (db_connect()->tableExists('payments')) {
            service('payments')->abandon();
        }

        return EXIT_SUCCESS;
    }
}
