<?php

namespace Modules\Documents\Services;

use Illuminate\Support\Collection;
use Modules\Documents\Models\DocumentGenerationLog;

/**
 * Who has already had a document printed, and when.
 *
 * Every "generate" already wrote a log row carrying the holder ids it covered,
 * but nothing read them back, so a clerk reprinting a spoiled batch had to
 * remember who was in it. holder_ids is a real MySQL json column, so the
 * lookup needs no extra table -- the history was there all along, just never
 * surfaced.
 *
 * Both ID cards and certificates ask through here so "already printed" means
 * the same thing on both screens.
 */
class DocumentPrintHistory
{
    /**
     * The last time each holder had this document type printed.
     *
     * @return Collection<int,\Modules\Documents\Models\DocumentGenerationLog> keyed by holder id
     */
    public function lastPrintedFor(string $documentType, string $holderType, array $holderIds): Collection
    {
        if ($holderIds === []) {
            return collect();
        }

        // Read the batches newest-first and keep the first mention of each
        // holder: that is their most recent print. Doing it in PHP keeps this
        // to one query -- a per-holder JSON query would be one round trip each.
        $logs = DocumentGenerationLog::query()
            ->where('document_type', $documentType)
            ->where('holder_type', $holderType)
            ->orderByDesc('generated_at')
            ->orderByDesc('id')
            ->get(['id', 'holder_ids', 'generated_at', 'generated_by', 'template_id']);

        $wanted = array_flip($holderIds);
        $found  = [];

        foreach ($logs as $log) {
            foreach ((array) $log->holder_ids as $id) {
                $id = (int) $id;

                if (isset($wanted[$id]) && ! isset($found[$id])) {
                    $found[$id] = $log;
                }
            }

            if (count($found) === count($wanted)) {
                break;  // every holder accounted for
            }
        }

        return collect($found);
    }

    /** Holder ids from the given list that have never had this document printed. */
    public function neverPrinted(string $documentType, string $holderType, array $holderIds): array
    {
        $printed = $this->lastPrintedFor($documentType, $holderType, $holderIds)->keys()->all();

        return array_values(array_diff($holderIds, $printed));
    }
}
