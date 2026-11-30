<?php

namespace Modules\Biometric\Tests\Concerns;

/** Byte-level builders for what a ZKTeco terminal sends. */
trait BuildsDevicePackets
{
    /**
     * The uint32 a ZKTeco device stores for a punch time (zkemsdk.c's EncodeTime,
     * the inverse of ZktecoClient::decodeTime).
     */
    protected function encodeTime(int $year, int $month, int $day, int $hour, int $minute, int $second): string
    {
        $t = ((((($year - 2000) * 12 + ($month - 1)) * 31 + ($day - 1)) * 24 + $hour) * 60 + $minute) * 60 + $second;

        return pack('V', $t);
    }

    /** One 40-byte attendance record in the F-series layout. */
    protected function legacyRecord(string $userId, string $timeBytes, int $status = 1, int $punch = 0): string
    {
        return pack('v', (int) $userId).str_pad($userId, 24, "\0").pack('C', $status).$timeBytes.pack('C', $punch).str_repeat("\0", 8);
    }
}
