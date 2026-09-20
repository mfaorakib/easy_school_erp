<?php

namespace Modules\QuestionBank\Services;

use Smalot\PdfParser\Parser;

class PdfTextExtractorService
{
    /** @throws \Exception if the file isn't a parseable PDF (encrypted/corrupt/scanned-image-only) */
    public function extractText(string $absolutePath): string
    {
        $text = trim((new Parser)->parseFile($absolutePath)->getText());

        if ($text === '') {
            throw new \RuntimeException(
                'No extractable text found in this PDF — it may be a scanned image without a text layer, which this feature does not OCR.'
            );
        }

        return $text;
    }
}
