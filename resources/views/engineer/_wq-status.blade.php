@php
    /* One row's status. A blank reading is "Not recorded"; a reading with no
       lower band can only ever be "Recorded"; the rest compare against the two
       limits the system is held to. Kept as a tiny view because the same HTML
       is emitted on first paint and again by the row's own input handler. */
    $n = is_numeric($v) ? (float) $v : null;
    /* unticked is a decision, blank is an omission — they cannot print the
       same word (mockup renderWater:3532) */
    if (! empty($off)) {
        [$cls, $txt] = ['idle', 'Not tested'];
    } elseif ($v === null || $v === '') {
        [$cls, $txt] = ['idle', 'Not recorded'];
    } else {
        $n = is_numeric(preg_replace('/[^\d.\-]/', '', (string) $v)) ? (float) preg_replace('/[^\d.\-]/', '', (string) $v) : null;
        if ($n === null || $lo === null) {
            [$cls, $txt] = ['', 'Recorded'];
        } elseif ($hi !== null && $n > $hi) {
            [$cls, $txt] = ['warn', 'Above limit'];
        } elseif ($n < $lo) {
            [$cls, $txt] = ['warn', 'Below limit'];
        } else {
            [$cls, $txt] = ['', 'Within limit'];
        }
    }
@endphp
<span class="status-dot {{ $cls }}"><i></i>{{ $txt }}</span>
