<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

final class RefreshKnowledge extends BaseCommand
{
    protected $group = 'Assistant';
    protected $name = 'knowledge:refresh';
    protected $description = 'Queue current knowledge documents for re-indexing.';

    public function run(array $params)
    {
        (new \App\Services\Assistant\Knowledge())->request('POST', 'refresh');
        CLI::write('Refresh queued. Check Admin → Knowledge base.');

        return EXIT_SUCCESS;
    }
}
