<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Allowed rows-per-page choices for table pagination filters.
     *
     * @var list<int>
     */
    public const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    /**
     * Resolve a validated per-page count from the request (defaults to 10).
     */
    protected function resolvePerPage(Request $request, int $default = 10): int
    {
        $requested = (int) $request->input('per_page', $default);

        return in_array($requested, self::PER_PAGE_OPTIONS, true) ? $requested : $default;
    }
}
