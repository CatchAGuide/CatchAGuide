<?php

namespace App\Services\Sales;

use App\Models\Employee;
use App\Models\SalesDocument;

/**
 * Copies a document into a new draft (row action "Duplicate"): same recipient, texts and
 * product cards with their snapshots, a fresh number/link and a new validity date.
 */
class SalesDocumentDuplicator
{
    public function __construct(
        private readonly SalesDocumentStateMapper $mapper,
        private readonly SalesDocumentWriter $writer,
    ) {}

    public function duplicate(SalesDocument $source, ?Employee $actor): SalesDocument
    {
        $header = $this->mapper->toHeader($source);
        $header['valid_until'] = $this->mapper->blankHeader()['valid_until'];

        $copy = $this->writer->save(new SalesDocument, $header, $this->mapper->toCards($source), $actor);

        // A duplicate is an alternative for the same request, so it stays in the same CRM case (D31).
        if ($source->source_type !== null && $source->source_id !== null) {
            $copy->forceFill(['source_type' => $source->source_type, 'source_id' => $source->source_id])->save();
        }

        return $copy;
    }
}
