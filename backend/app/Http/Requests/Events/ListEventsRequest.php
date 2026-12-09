<?php

namespace App\Http\Requests\Events;

use Illuminate\Foundation\Http\FormRequest;

class ListEventsRequest extends FormRequest
{
    public const PAGE_SIZES = [20, 30, 50, 80];

    public const SORTABLE = ['occurrence', 'title', 'created_at'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'from' => ['nullable', 'date'],
            // Compared with 'from' only when it is sent; otherwise Laravel would read 'from' as a date.
            'to' => ['nullable', 'date', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            'when' => ['nullable', 'in:past,upcoming'],
            'sort' => ['nullable', 'in:'.implode(',', self::SORTABLE)],
            'direction' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'in:'.implode(',', self::PAGE_SIZES)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
