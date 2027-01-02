<?php

namespace App\Services;

use CodeIgniter\Database\BaseBuilder;
use RuntimeException;
use Throwable;

trait LocksBookings
{
    private function atomic(callable $operation): mixed
    {
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Cannot start booking transaction.');
        }
        try {
            $result = $operation();
            if (!$this->db->transStatus() || !$this->db->transCommit()) {
                throw new RuntimeException('Booking transaction failed.');
            }

            return $result;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function lock(BaseBuilder $query): ?array
    {
        $sql = $query->getCompiledSelect();
        $result = $this->db->query($sql . ($this->db->DBDriver === 'MySQLi' ? ' FOR UPDATE' : ''));
        if (!$result) {
            throw new RuntimeException('Booking lock failed.');
        }

        return $result->getRowArray();
    }
}
