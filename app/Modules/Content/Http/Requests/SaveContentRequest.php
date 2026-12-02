<?php

namespace App\Modules\Content\Http\Requests;

use App\Modules\Content\BlockDocument;
use Illuminate\Foundation\Http\FormRequest;

/**
 * An editor autosave: the document and the revision it was based on. The block
 * structure itself is validated by BlockDocument inside SaveContent. Authorization
 * happens in route middleware.
 */
class SaveContentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'blocks' => ['present', 'array', 'list', 'max:'.BlockDocument::MAX_BLOCKS],
            'revision' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<mixed>
     */
    public function blocks(): array
    {
        return (array) $this->input('blocks', []);
    }
}
