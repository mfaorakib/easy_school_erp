<?php

namespace Modules\Biometric\Tests\Unit;

use Modules\Biometric\Support\ZktecoClient;
use Modules\Biometric\Support\ZktecoException;
use Modules\Biometric\Tests\Concerns\BuildsDevicePackets;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Pure protocol logic - no device, no database. (Extends the app TestCase only
 * because skipping a bad record writes a log line, which needs the framework.)
 */
class ZktecoClientTest extends TestCase
{
    use BuildsDevicePackets;

    // ---------------------------------------------------------- decodeTime

    public static function punchTimes(): array
    {
        return [
            'on the hour, midnight' => [2026, 3, 9, 0, 0, 0],
            'on the hour' => [2026, 3, 9, 8, 0, 0],
            'single-digit minute and second' => [2026, 3, 9, 8, 5, 7],
            'single-digit second only' => [2026, 3, 9, 8, 15, 7],
            'single-digit minute only' => [2026, 3, 9, 8, 5, 17],
            'both nine' => [2026, 11, 30, 9, 9, 9],
            'end of day' => [2026, 12, 31, 23, 59, 59],
            'leap day' => [2028, 2, 29, 12, 0, 1],
            'the epoch of the format' => [2000, 1, 1, 0, 0, 0],
        ];
    }

    #[DataProvider('punchTimes')]
    public function test_a_punch_time_round_trips(int $y, int $m, int $d, int $h, int $i, int $s): void
    {
        $decoded = ZktecoClient::decodeTime($this->encodeTime($y, $m, $d, $h, $i, $s));

        $this->assertInstanceOf(\DateTime::class, $decoded);
        $this->assertSame(sprintf('%04d-%02d-%02d %02d:%02d:%02d', $y, $m, $d, $h, $i, $s), $decoded->format('Y-m-d H:i:s'));
    }

    /** The reported crash: createFromFormat('...-i-s') needs two digits, so minute or second 0-9 returned false. */
    public function test_every_minute_and_second_from_0_to_9_decodes(): void
    {
        for ($minute = 0; $minute <= 9; $minute++) {
            for ($second = 0; $second <= 9; $second++) {
                $decoded = ZktecoClient::decodeTime($this->encodeTime(2026, 5, 4, 8, $minute, $second));

                $this->assertNotNull($decoded, "08:0{$minute}:0{$second} must decode");
                $this->assertSame(sprintf('08:%02d:%02d', $minute, $second), $decoded->format('H:i:s'));
            }
        }
    }

    public function test_a_date_that_does_not_exist_decodes_to_null_instead_of_rolling_over_or_throwing(): void
    {
        $this->assertNull(ZktecoClient::decodeTime($this->encodeTime(2026, 2, 30, 8, 0, 0)));
        $this->assertNull(ZktecoClient::decodeTime($this->encodeTime(2026, 2, 29, 8, 0, 0))); // 2026 is not a leap year
        $this->assertNull(ZktecoClient::decodeTime($this->encodeTime(2026, 4, 31, 8, 0, 0)));
        $this->assertNull(ZktecoClient::decodeTime('ab')); // short read
    }

    public function test_no_possible_four_byte_value_can_throw(): void
    {
        foreach ([0, 1, 59, 60, 3599, 86399, 2147483647, 3000000000, 4294967295] as $raw) {
            $decoded = ZktecoClient::decodeTime(pack('V', $raw));

            $this->assertTrue($decoded === null || $decoded instanceof \DateTime, "value {$raw}");
        }
    }

    // ------------------------------------------------------------- records

    private function parse(string $method, string $bytes): array
    {
        $client = new ZktecoClient('127.0.0.1');

        return (new ReflectionMethod($client, $method))->invoke($client, $bytes);
    }

    public function test_a_corrupt_record_is_skipped_and_the_good_ones_around_it_are_kept(): void
    {
        $bytes = $this->legacyRecord('101', $this->encodeTime(2026, 3, 9, 8, 5, 7))
            .$this->legacyRecord('102', $this->encodeTime(2026, 2, 31, 8, 0, 0)) // no such day
            .$this->legacyRecord('103', $this->encodeTime(2026, 3, 9, 0, 0, 0));

        $logs = $this->parse('parseLegacyRecords', $bytes);

        $this->assertSame(['101', '103'], array_column($logs, 'device_user_id'));
        $this->assertSame('2026-03-09 08:05:07', $logs[0]['timestamp']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-03-09 00:00:00', $logs[1]['timestamp']->format('Y-m-d H:i:s'));
    }

    public function test_the_short_and_medium_layouts_skip_bad_records_too(): void
    {
        $bad = $this->encodeTime(2026, 4, 31, 1, 2, 3);
        $good = $this->encodeTime(2026, 4, 30, 1, 2, 3);

        $short = pack('vC', 7, 1).$bad.pack('C', 0).pack('vC', 8, 1).$good.pack('C', 0);
        $this->assertSame(['8'], array_column($this->parse('parseShortRecords', $short), 'device_user_id'));

        $medium = pack('V', 7).$bad.pack('CC', 1, 0).'  '.pack('V', 0)
            .pack('V', 8).$good.pack('CC', 1, 0).'  '.pack('V', 0);
        $this->assertSame(['8'], array_column($this->parse('parseMediumRecords', $medium), 'device_user_id'));
    }

    public function test_a_device_user_id_that_is_not_valid_utf8_falls_back_to_the_numeric_uid(): void
    {
        // MySQL refuses invalid UTF-8, which used to abort the whole sync.
        $record = pack('v', 42)."\xFF\xFE\xC3".str_repeat("\0", 21).pack('C', 1).$this->encodeTime(2026, 3, 9, 8, 0, 0).pack('C', 0).str_repeat("\0", 8);

        $logs = $this->parse('parseLegacyRecords', $record);

        $this->assertSame(['42'], array_column($logs, 'device_user_id'));
    }

    public function test_a_trailing_partial_record_is_ignored(): void
    {
        $bytes = $this->legacyRecord('101', $this->encodeTime(2026, 3, 9, 8, 0, 0)).str_repeat("\1", 17);

        $this->assertCount(1, $this->parse('parseLegacyRecords', $bytes));
    }

    // ---------------------------------------------------------------- IPv6

    public static function addresses(): array
    {
        return [
            'ipv4' => ['192.168.1.201', 4370, 'tcp://192.168.1.201:4370'],
            'ipv6 loopback' => ['::1', 4370, 'tcp://[::1]:4370'],
            'ipv6 full' => ['2001:db8::8a2e:370:7334', 4380, 'tcp://[2001:db8::8a2e:370:7334]:4380'],
            'already bracketed' => ['[::1]', 4370, 'tcp://[::1]:4370'],
        ];
    }

    #[DataProvider('addresses')]
    public function test_the_socket_address_brackets_ipv6(string $ip, int $port, string $expected): void
    {
        $this->assertSame($expected, (new ZktecoClient($ip, $port))->socketAddress());
    }

    public function test_connecting_to_a_closed_ipv6_port_fails_cleanly(): void
    {
        $this->expectException(ZktecoException::class);
        $this->expectExceptionMessageMatches('/\[::1\]:1\b/');

        (new ZktecoClient('::1', 1, 0, 2))->connect();
    }
}
