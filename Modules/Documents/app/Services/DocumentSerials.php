<?php

namespace Modules\Documents\Services;

use Illuminate\Support\Facades\DB;
use Modules\Documents\Models\DocumentGenerationLog;
use Modules\Documents\Models\DocumentSerial;

/**
 * Hands out the printed serial number (CERT-2026-000123) of every certificate or
 * letter that is issued.
 *
 * - One serial per (generation, holder). A fresh "generate" is a new issue and
 *   gets the next numbers; a replay of that generation finds its rows again and
 *   shows the SAME serials - it never mints.
 * - Sequential per year, race-safe: the year's counter row is locked
 *   (SELECT ... FOR UPDATE) for the short time a batch reserves its block, so
 *   concurrent generations are serialised and cannot be handed the same number.
 *   The unique (year, seq) / serial_no keys are the backstop.
 * - A generation made before serials existed has none; the first replay mints
 *   them (stamped with the year it was generated in) and from then on they are
 *   stable like any other.
 */
class DocumentSerials
{
    /** holder_id used for a general certificate, which has no holder. */
    public const NO_HOLDER = 0;

    public function prefix(): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) config('documents.serial_prefix', 'CERT')) ?? '');

        return $prefix === '' ? 'CERT' : $prefix;
    }

    public function format(int $year, int $seq): string
    {
        return sprintf('%s-%d-%06d', $this->prefix(), $year, $seq);
    }

    /**
     * The serial of each holder in this generation, minting the ones that do not
     * have one yet.
     *
     * @param  list<int>  $holderIds  empty for a general (no-holder) certificate
     * @return array<int,string> holder id (0 = no holder) => serial no
     */
    public function forLog(DocumentGenerationLog $log, array $holderIds): array
    {
        $holderIds = $holderIds === []
            ? [self::NO_HOLDER]
            : array_values(array_unique(array_map('intval', $holderIds)));

        $have = $this->existing($log, $holderIds);
        $missing = array_values(array_diff($holderIds, array_keys($have)));

        if ($missing === []) {
            return $have;
        }

        return $have + $this->mint($log, $missing);
    }

    /** @return array<int,string> */
    private function existing(DocumentGenerationLog $log, array $holderIds, bool $lock = false): array
    {
        $query = DocumentSerial::query()
            ->where('generation_log_id', $log->id)
            ->whereIn('holder_id', $holderIds);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->pluck('serial_no', 'holder_id')->all();
    }

    /**
     * @param  list<int>  $holderIds  holders of this generation that still have no serial
     * @return array<int,string>
     */
    private function mint(DocumentGenerationLog $log, array $holderIds): array
    {
        $year = (int) ($log->generated_at?->year ?? now()->year);

        return DB::transaction(function () use ($log, $holderIds, $year) {
            // Take the year's counter lock FIRST: it serialises every minter, and
            // the locking re-read below then sees whatever the winner committed.
            DB::table('document_serial_counters')->insertOrIgnore(['serial_year' => $year, 'last_seq' => 0]);
            $seq = (int) DB::table('document_serial_counters')->where('serial_year', $year)->lockForUpdate()->value('last_seq');

            // Another request may have minted for this very generation while we waited.
            $minted = $this->existing($log, $holderIds, lock: true);
            $now = now();
            $rows = [];

            foreach ($holderIds as $holderId) {
                if (isset($minted[$holderId])) {
                    continue;
                }

                $seq++;
                $serial = $this->format($year, $seq);
                $minted[$holderId] = $serial;
                $rows[] = [
                    'serial_no' => $serial,
                    'serial_year' => $year,
                    'serial_seq' => $seq,
                    'generation_log_id' => $log->id,
                    'certificate_template_id' => $log->template_id,
                    'holder_type' => (string) $log->holder_type,
                    'holder_id' => $holderId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($rows !== []) {
                DB::table('document_serials')->insert($rows);
                DB::table('document_serial_counters')->where('serial_year', $year)->update(['last_seq' => $seq]);
            }

            return $minted;
        });
    }
}
