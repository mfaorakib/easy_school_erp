<?php

namespace Modules\Biometric\Support;

use Illuminate\Support\Facades\Log;

/**
 * TCP client for the classic ZKTeco/ZKSoftware standalone-terminal protocol
 * (port 4370) used by the F-series (F18/F19/F22) and most older/budget
 * standalone fingerprint terminals — NOT the newer ADMS/PUSH-SDK protocol
 * used by higher-end cloud-capable models.
 *
 * Ported from the well-established, MIT-licensed open-source `pyzk` project
 * (https://github.com/fananimi/pyzk), which reverse-engineered this from
 * ZKTeco's own `zkemsdk.c`. The header/checksum/TCP-framing and the
 * single-packet buffered-read path are faithful ports and should work
 * as-is. The rare case where a single sync pulls SO many new records that
 * the device has to split its answer across multiple TCP packets is
 * intentionally NOT implemented (see readChunk()) — this device class has a
 * small enough log buffer (a few thousand entries) that a routine sync
 * every few minutes/hours will never hit that path in practice. If it ever
 * does, fix that one method rather than guessing at undocumented framing.
 *
 * UNVERIFIED AGAINST REAL HARDWARE — written without a physical device
 * available. Use testConnection()/getVersion() first against the real F22
 * before relying on getAttendanceLogs() for anything important.
 */
class ZktecoClient
{
    private const CMD_ATTLOG_RRQ = 13;

    private const CMD_GET_FREE_SIZES = 50;

    private const CMD_CONNECT = 1000;

    private const CMD_EXIT = 1001;

    private const CMD_GET_VERSION = 1100;

    private const CMD_AUTH = 1102;

    private const CMD_PREPARE_DATA = 1500;

    private const CMD_DATA = 1501;

    private const CMD_FREE_DATA = 1502;

    private const CMD_PREPARE_BUFFER = 1503;

    private const CMD_READ_BUFFER = 1504;

    private const CMD_ACK_OK = 2000;

    private const CMD_ACK_UNAUTH = 2005;

    private const TCP_HEADER_MARK_1 = 20560;

    private const TCP_HEADER_MARK_2 = 32130;

    /** @var resource|null */
    private $socket;

    private int $sessionId = 0;

    private int $replyId = 0xFFFE;

    private bool $connected = false;

    public function __construct(
        private readonly string $ip,
        private readonly int $port = 4370,
        private readonly int $commKey = 0,
        private readonly int $timeoutSeconds = 8,
    ) {}

    public function connect(): void
    {
        $socket = @stream_socket_client($this->socketAddress(), $errno, $errstr, $this->timeoutSeconds);
        if ($socket === false) {
            throw new ZktecoException('Could not reach the device at '.$this->hostPort()." ({$errstr}, code {$errno}).");
        }
        stream_set_timeout($socket, $this->timeoutSeconds);
        $this->socket = $socket;

        $this->sessionId = 0;
        $this->replyId = 0xFFFE;

        $response = $this->sendCommand(self::CMD_CONNECT);
        $this->sessionId = $response['session'];

        if ($response['code'] === self::CMD_ACK_UNAUTH) {
            $key = $this->makeCommKey($this->commKey, $this->sessionId);
            $authResponse = $this->sendCommand(self::CMD_AUTH, $key);
            if (! $authResponse['status']) {
                throw new ZktecoException('Device rejected authentication — check the comm key.');
            }
        } elseif (! $response['status']) {
            throw new ZktecoException("Device refused the connection (response code {$response['code']}).");
        }

        $this->connected = true;
    }

    /**
     * The stream-socket address. An IPv6 literal must be bracketed
     * (`tcp://[::1]:4370`): unbracketed, its own colons are read as the
     * host/port separator and the connection can never be made.
     */
    public function socketAddress(): string
    {
        return 'tcp://'.$this->hostPort();
    }

    private function hostPort(): string
    {
        $host = $this->ip;
        if (str_contains($host, ':') && ! str_starts_with($host, '[')) {
            $host = "[{$host}]";
        }

        return "{$host}:{$this->port}";
    }

    public function disconnect(): void
    {
        if ($this->connected) {
            try {
                $this->sendCommand(self::CMD_EXIT);
            } catch (\Throwable) {
                // best-effort — we're closing the socket regardless
            }
        }
        if ($this->socket) {
            fclose($this->socket);
            $this->socket = null;
        }
        $this->connected = false;
    }

    /** Best-effort firmware/version string, for a human-readable "Test Connection" result. */
    public function getVersion(): ?string
    {
        try {
            $response = $this->sendCommand(self::CMD_GET_VERSION, '', 1024);

            return $response['status'] ? trim(rtrim($response['data'], "\0")) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array{records:int, users:int, fingers:int, cards:int} */
    public function readSizes(): array
    {
        $response = $this->sendCommand(self::CMD_GET_FREE_SIZES, '', 1024);
        if (! $response['status']) {
            throw new ZktecoException('Device rejected the free-size query.');
        }

        $data = $response['data'];
        if (strlen($data) < 80) {
            return ['records' => 0, 'users' => 0, 'fingers' => 0, 'cards' => 0];
        }

        $fields = array_values(unpack('V20', substr($data, 0, 80)));

        return [
            'users' => $fields[4],
            'fingers' => $fields[6],
            'records' => $fields[8],
            'cards' => $fields[12],
        ];
    }

    /**
     * Every attendance punch currently stored on the device.
     *
     * @return array<int, array{device_user_id:string, timestamp:\DateTime, status:int, punch:int}> records with an undecodable timestamp are skipped
     */
    public function getAttendanceLogs(): array
    {
        $sizes = $this->readSizes();
        if (($sizes['records'] ?? 0) === 0) {
            return [];
        }

        [$buffer, $bufferSize] = $this->readWithBuffer(self::CMD_ATTLOG_RRQ);
        if ($bufferSize < 4) {
            return [];
        }

        $totalSize = unpack('V', substr($buffer, 0, 4))[1];
        $recordSize = $sizes['records'] > 0 ? intdiv($totalSize, $sizes['records']) : 0;
        $data = substr($buffer, 4);

        return match ($recordSize) {
            8 => $this->parseShortRecords($data),
            16 => $this->parseMediumRecords($data),
            default => $this->parseLegacyRecords($data),
        };
    }

    protected function parseShortRecords(string $data): array
    {
        $logs = [];
        for ($offset = 0; $offset + 8 <= strlen($data); $offset += 8) {
            $fields = unpack('vuid/Cstatus/a4ts/Cpunch', substr($data, $offset, 8));
            $this->addLog($logs, (string) $fields['uid'], $fields['ts'], $fields['status'], $fields['punch']);
        }

        return $logs;
    }

    protected function parseMediumRecords(string $data): array
    {
        $logs = [];
        for ($offset = 0; $offset + 16 <= strlen($data); $offset += 16) {
            $fields = unpack('Vuser_id/a4ts/Cstatus/Cpunch/a2reserved/Vworkcode', substr($data, $offset, 16));
            $this->addLog($logs, (string) $fields['user_id'], $fields['ts'], $fields['status'], $fields['punch']);
        }

        return $logs;
    }

    /** The 40-byte record layout — the common format on F-series terminals. */
    protected function parseLegacyRecords(string $data): array
    {
        $logs = [];
        for ($offset = 0; $offset + 40 <= strlen($data); $offset += 40) {
            $fields = unpack('vuid/a24user_id/Cstatus/a4ts/Cpunch/a8space', substr($data, $offset, 40));

            // A C string: it ends at the first NUL, whatever junk follows. A name
            // that is not valid UTF-8 could not be stored (MySQL refuses it and
            // the whole sync would abort), so fall back to the numeric uid.
            $nul = strpos($fields['user_id'], "\0");
            $userId = $nul === false ? $fields['user_id'] : substr($fields['user_id'], 0, $nul);
            if ($userId === '' || ! mb_check_encoding($userId, 'UTF-8')) {
                $userId = (string) $fields['uid'];
            }

            $this->addLog($logs, $userId, $fields['ts'], $fields['status'], $fields['punch']);
        }

        return $logs;
    }

    /**
     * Appends one punch to $logs - unless its timestamp is garbage, in which
     * case that single record is skipped with a warning. One corrupt record
     * (a flaky device, a half-written flash block) must never abort the sync of
     * the thousands of good ones around it, nor keep failing it forever.
     *
     * @param  array<int, array<string, mixed>>  $logs
     */
    private function addLog(array &$logs, string $deviceUserId, string $timeBytes, int $status, int $punch): void
    {
        $timestamp = self::decodeTime($timeBytes);

        if ($timestamp === null) {
            Log::warning('Biometric: skipped a punch record with an undecodable timestamp.', [
                'device_user_id' => $deviceUserId,
                'raw_time' => bin2hex($timeBytes),
            ]);

            return;
        }

        $logs[] = [
            'device_user_id' => $deviceUserId,
            'timestamp' => $timestamp,
            'status' => $status,
            'punch' => $punch,
        ];
    }

    /**
     * Reproduces zkemsdk.c's DecodeTime: a device-local timestamp packed into one uint32.
     *
     * The value is a mixed-radix number (seconds, minutes, hours, days-of-31,
     * months-of-12, years since 2000), so the day/month it yields can be one
     * that does not exist (Feb 31, "month 0 day 0" on a blank flash cell).
     * Those return null instead of throwing or silently rolling into March.
     *
     * Built by sprintf with zero-padded fields: the earlier
     * DateTime::createFromFormat('Y-n-j-G-i-s', ...) demanded TWO digits for
     * minute and second, so any punch at hh:mm:0s or hh:0m:ss returned false and
     * took the whole sync down with it.
     */
    public static function decodeTime(string $bytes): ?\DateTime
    {
        if (strlen($bytes) < 4) {
            return null;
        }

        $t = unpack('V', $bytes)[1];

        $second = $t % 60;
        $t = intdiv($t, 60);
        $minute = $t % 60;
        $t = intdiv($t, 60);
        $hour = $t % 24;
        $t = intdiv($t, 24);
        $day = $t % 31 + 1;
        $t = intdiv($t, 31);
        $month = $t % 12 + 1;
        $t = intdiv($t, 12);
        $year = $t + 2000;

        if (! checkdate($month, $day, $year)) {
            return null;
        }

        return new \DateTime(sprintf('%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second));
    }

    /**
     * The "prepare buffer then read" exchange used for attendance/user dumps.
     *
     * @return array{0:string,1:int} [rawBytes, byteCount]
     */
    private function readWithBuffer(int $command, int $fct = 0, int $ext = 0): array
    {
        $maxChunk = 0xFFC0;
        $commandString = pack('CvVV', 1, $command, $fct, $ext);

        $response = $this->sendCommand(self::CMD_PREPARE_BUFFER, $commandString, 1024);
        if (! $response['status']) {
            throw new ZktecoException('Device does not support buffered reads.');
        }

        if ($response['code'] === self::CMD_DATA) {
            return [$response['data'], strlen($response['data'])];
        }

        $size = unpack('V', substr($response['data'], 0, 4))[1];
        $remain = $size % $maxChunk;
        $packets = intdiv($size - $remain, $maxChunk);

        $data = '';
        $start = 0;
        for ($i = 0; $i < $packets; $i++) {
            $data .= $this->readChunk($start, $maxChunk);
            $start += $maxChunk;
        }
        if ($remain > 0) {
            $data .= $this->readChunk($start, $remain);
            $start += $remain;
        }

        try {
            $this->sendCommand(self::CMD_FREE_DATA);
        } catch (\Throwable) {
            // best-effort cleanup only
        }

        return [$data, $start];
    }

    private function readChunk(int $start, int $size): string
    {
        $response = $this->sendCommand(self::CMD_READ_BUFFER, pack('VV', $start, $size), $size + 32);

        if ($response['code'] === self::CMD_DATA) {
            return $response['data'];
        }

        // A single chunk itself needing multi-packet reassembly is undocumented
        // territory we intentionally didn't guess at — see the class docblock.
        throw new ZktecoException(
            "Device split a {$size}-byte chunk across multiple packets, which this client ".
            'does not support (unusual for this device class — normally only happens on a '.
            'huge first-time backfill). Try syncing more often so fewer records accumulate, '.
            'or clear old logs on the device after a successful sync.'
        );
    }

    /** @return array{status:bool, code:int, session:int, data:string} */
    private function sendCommand(int $command, string $commandString = '', int $expectedResponseSize = 8): array
    {
        if (! $this->socket) {
            throw new ZktecoException('Not connected to the device.');
        }

        [$buf, $this->replyId] = $this->createHeader($command, $commandString, $this->sessionId, $this->replyId);
        $packet = $this->createTcpTop($buf);

        if (fwrite($this->socket, $packet) === false) {
            throw new ZktecoException('Failed to write to the device socket.');
        }

        $tcpTop = $this->readExact(8);
        $announced = $this->parseTcpTop($tcpTop);
        if ($announced < 8) {
            throw new ZktecoException('Device sent an invalid response frame.');
        }

        $rest = $this->readExact($announced);
        $header = array_values(unpack('v4', substr($rest, 0, 8)));
        $payload = substr($rest, 8);

        $responseCode = $header[0];
        $this->replyId = $header[3];

        return [
            'status' => in_array($responseCode, [self::CMD_ACK_OK, self::CMD_PREPARE_DATA, self::CMD_DATA], true),
            'code' => $responseCode,
            'session' => $header[2],
            'data' => $payload,
        ];
    }

    private function readExact(int $length): string
    {
        $data = '';
        while (strlen($data) < $length) {
            $chunk = fread($this->socket, $length - strlen($data));
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($this->socket);
                if ($meta['timed_out']) {
                    throw new ZktecoException("Timed out waiting for a response from the device (expected {$length} bytes).");
                }
                if (feof($this->socket)) {
                    throw new ZktecoException('The device closed the connection unexpectedly.');
                }

                continue;
            }
            $data .= $chunk;
        }

        return $data;
    }

    private function createHeader(int $command, string $commandString, int $sessionId, int $replyId): array
    {
        $withZeroChecksum = pack('v4', $command, 0, $sessionId, $replyId).$commandString;
        $checksum = $this->createChecksum($withZeroChecksum);

        $replyId++;
        if ($replyId >= 0xFFFF) {
            $replyId -= 0xFFFF;
        }

        return [pack('v4', $command, $checksum, $sessionId, $replyId).$commandString, $replyId];
    }

    /** Faithful port of zkemsdk.c's checksum, including its `USHRT_MAX=65535` (not 65536) quirk. */
    private function createChecksum(string $bytes): int
    {
        $length = strlen($bytes);
        $checksum = 0;
        $i = 0;
        while ($length > 1) {
            $checksum += ord($bytes[$i]) | (ord($bytes[$i + 1]) << 8);
            if ($checksum > 0xFFFF) {
                $checksum -= 0xFFFF;
            }
            $i += 2;
            $length -= 2;
        }
        if ($length) {
            $checksum += ord($bytes[$i]);
        }
        while ($checksum > 0xFFFF) {
            $checksum -= 0xFFFF;
        }

        $checksum = -$checksum - 1;
        while ($checksum < 0) {
            $checksum += 0xFFFF;
        }

        return $checksum;
    }

    private function createTcpTop(string $packet): string
    {
        return pack('vvV', self::TCP_HEADER_MARK_1, self::TCP_HEADER_MARK_2, strlen($packet)).$packet;
    }

    private function parseTcpTop(string $packet): int
    {
        if (strlen($packet) < 8) {
            return 0;
        }
        $fields = unpack('vm1/vm2/Vlen', substr($packet, 0, 8));
        if ($fields['m1'] === self::TCP_HEADER_MARK_1 && $fields['m2'] === self::TCP_HEADER_MARK_2) {
            return $fields['len'];
        }

        return 0;
    }

    /** Ported from commpro.c's MakeKey — scrambles the comm password with the session id. */
    private function makeCommKey(int $key, int $sessionId, int $ticks = 50): string
    {
        $k = 0;
        for ($i = 0; $i < 32; $i++) {
            $k = ($key & (1 << $i)) ? (($k << 1) | 1) : ($k << 1);
        }
        $k = ($k + $sessionId) & 0xFFFFFFFF;

        $bytes = array_values(unpack('C4', pack('V', $k)));
        $bytes = [$bytes[0] ^ 90, $bytes[1] ^ 75, $bytes[2] ^ 83, $bytes[3] ^ 79]; // XOR with 'Z','K','S','O'
        $packed = pack('C4', ...$bytes);

        $halves = array_values(unpack('v2', $packed));
        $packed = pack('v2', $halves[1], $halves[0]);

        $b = $ticks & 0xFF;
        $bytes = array_values(unpack('C4', $packed));

        return pack('C4', $bytes[0] ^ $b, $bytes[1] ^ $b, $b, $bytes[3] ^ $b);
    }
}
