<?php
/* The panel's own derivations, written as a plain PHP file rather than a
   `@php` block so BOTH the document and the swappable panel can `require` it.

   `@include` is a separate scope in Blade: a `@php` block inside one cannot
   hand a variable back to the file that included it. This started life as
   `@include('engineer._master-boot')` and every page threw "Undefined variable
   $tabsMeta" — splitting the panel out would have silently broken the whole
   screen had the tests not caught it.

   Deliberately no output and no HTML: it is shared state, and a partial that
   prints something is a partial that appears twice after a swap. */
$tabsMeta = [
    'customers' => ['label' => 'Customers', 'search' => 'Search customers'],
    'plants' => ['label' => 'Plants', 'search' => 'Search plants'],
    'systems' => ['label' => 'Water systems', 'search' => 'Search systems'],
    'chemicals' => ['label' => 'Chemicals', 'search' => 'Search chemicals'],
];

/* The one URL builder the tab strip, the toolbar and Reset share, so the same
   screen address cannot be spelled three ways. */
$base = fn (array $extra = []) => route('engineer.master', array_merge(
    ['tab' => $tab, 'q' => $q ?: null, 'filter' => $filter ?: null], $extra));

$addLabel = 'Add ' . substr($tab, 0, -1);

/* Add and Edit are the same form: `add` opens it on an empty record, `edit` on
   a saved one. Both are in the URL, so Back closes the panel. */
$isEdit = in_array($mode ?? null, ['edit', 'add'], true);

/* What a delete takes with it, read off the row's own counts. A customer owns
   its plants, a plant owns its systems, and each of those cascades — a reader
   told "3 plants and 5 systems" can decide instead of finding out. */
$cascade = fn ($row) => collect(match ($tab) {
    'customers' => [
        $row->plants_count ? $row->plants_count . ' ' . Str::plural('plant', $row->plants_count) : null,
        $row->systems_count ? $row->systems_count . ' ' . Str::plural('system', $row->systems_count) : null,
    ],
    'plants' => [$row->systems_count ? $row->systems_count . ' ' . Str::plural('system', $row->systems_count) : null],
    default => [],
})->filter()->implode(' and ');

$rowName = fn ($row) => match ($tab) {
    'customers' => $row->customer_name,
    'plants' => $row->plant_name,
    'systems' => $row->name,
    'chemicals' => $row->chemical_name,
};
