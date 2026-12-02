<?php

namespace App\Modules\Content\Exceptions;

use App\Modules\Content\Models\Content;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A save named a revision that is no longer current: someone (or another tab)
 * saved in between. Rendered as 409 with the current document, so the editor can
 * offer to reload it or to overwrite it.
 */
class ContentConflict extends RuntimeException
{
    public function __construct(public readonly ?Content $current)
    {
        parent::__construct('The document changed since it was loaded.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => __('content.errors.conflict'),
            'revision' => $this->current->revision ?? 0,
            'blocks' => $this->current->blocks ?? [],
        ], 409);
    }
}
