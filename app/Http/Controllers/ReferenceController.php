<?php

namespace App\Http\Controllers;

use App\Support\Reference;
use Illuminate\Http\JsonResponse;

/**
 * The five reference catalogues as JSON.
 *
 * This is the endpoint the build rule asks for: a dropdown's options come from
 * the API, not from a literal array inside a component. The Blade pages read
 * the same `App\Support\Reference` directly — a server-rendered `<select>` does
 * not need a second round trip — but nothing outside these five lists is
 * offered, and both callers read one source.
 *
 * Every catalogue is one route so a picker can be refreshed on its own:
 *
 *   GET /api/reference/sections        1 … 9
 *   GET /api/reference/business-types  Outright, Contract
 *   GET /api/reference/industries      the eighteen the live form prints
 *   GET /api/reference/units           kg, liter, m3, pcs
 *   GET /api/reference/programs        OCWS, CCWS, BWS, RO (code + label)
 *
 * The answer is `{ data: [{ value, label }] }` — `value` is what a record
 * stores, `label` is what a screen prints. They are the same word except for
 * treatment programs.
 */
class ReferenceController extends Controller
{
    /** The route segment the client asks for => the catalogue it names. */
    private const ROUTES = [
        'sections' => 'sections',
        'business-types' => 'business_types',
        'industries' => 'industries',
        'units' => 'units',
        'programs' => 'programs',
    ];

    public function show(string $catalogue): JsonResponse
    {
        $key = self::ROUTES[$catalogue] ?? null;
        if ($key === null) {
            abort(404);
        }

        /* `list` because `array_column`-style helpers and JSON must both see a
           plain list, not a keyed map. */
        return response()->json([
            'data' => array_values(Reference::rows($key)),
        ]);
    }
}
