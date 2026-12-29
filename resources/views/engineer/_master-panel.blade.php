@php require resource_path('views/engineer/_master-base.php'); @endphp
<div class="mstack">
    {{-- the mockup's `.bar` (master.html:10): three controls on one bare row,
         NOT a card. Wrapped in `card` it measured 86px against the mockup's
         44 — 20px of card padding above and below a 44px row — which pushed
         the table card 60px down the page and made everything below it read
         as a different page. --}}
    <section data-anim="page" class="mbar">
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
            <nav class="mtabs" aria-label="Master data sections">
                {{-- the white plate is one element, not each link's background, so
                     it can slide between tabs (panel.js places it; a fresh node
                     from a swap carries it along). aria-hidden: it is decoration. --}}
                <span class="mtabs-pill" aria-hidden="true"></span>
                @foreach ($tabsMeta as $key => $meta)
                    <a href="{{ route('engineer.master', ['tab' => $key]) }}"
                       @if ($tab === $key) aria-current="page" @endif>
                        {{ $meta['label'] }}
                        <b class="tabular-nums">{{ $counts[$key] }}</b>
                    </a>
                @endforeach
            </nav>

            <div class="ml-auto flex shrink-0 flex-wrap items-center justify-end gap-2.5 mtools">
                <form method="GET" action="{{ route('engineer.master') }}" class="flex flex-wrap items-center gap-2.5" data-no-splash>
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <label class="relative shrink">
                        <span class="sr-only">{{ $tabsMeta[$tab]['search'] }}</span>
                        <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-faint" />
                        <input type="search" name="q" value="{{ $q }}" placeholder="{{ $tabsMeta[$tab]['search'] }}" class="field mtools-q pl-9">
                    </label>
                    {{-- one control, four lists: the options are the values this
                         tab's rows carry, so a choice always has rows behind it --}}
                    {{-- No inline `onchange="this.form.submit()"`: that call
                         bypasses the `submit` event entirely, so panel.js could
                         never catch it and the filter would be the one control
                         that still reloaded the whole document. panel.js reads
                         the filter's `change` instead. --}}
                    <select name="filter" class="field mtools-f shrink" aria-label="Filter by {{ strtolower($filterLabel) }}">
                        <option value="">{{ $filterPlaceholder }}</option>
                        @foreach ($filterOptions as $option)
                            <option value="{{ $option }}" @selected($filter === $option)>{{ $option }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="sr-only">Search</button>
                    @if ($q !== '' || $filter !== '')
                        <a href="{{ route('engineer.master', ['tab' => $tab]) }}" class="btn mtools-f">Reset</a>
                    @endif
                </form>
                <a href="{{ $base(['add' => 1]) }}" class="btn btn-primary mtools-add">
                    <x-icon name="plus" class="h-3.5 w-3.5" />{{ $addLabel }}
                </a>
            </div>
        </div>
    </section>

    <section data-anim="card" class="card">
        <div class="mcardhead">
            <h2 class="text-[16px] font-semibold text-ink">{{ $tabsMeta[$tab]['label'] }}</h2>
            <p class="text-[12.5px] text-muted">{{ $subtitle }}</p>
        </div>

        <div class="mheadtbl overflow-x-auto">
            {{-- the cells' padding, type and rules live in `.mtbl` (app.css), so
                 this table and the four tabs it serves cannot drift apart.
                 The sixth column's width share is the CHEMICAL table's alone:
                 the mockup scopes it `.chemtbl`, and applying 24/13/11/15/22/15
                 to Customers (9 columns) and Plants (6 different ones) spread
                 their content thin — "Treatment program" wrapped onto two
                 lines because that share was never meant for it. --}}
            <table class="mtbl border-collapse {{ ['chemicals' => 'chemtbl', 'customers' => 'custtbl', 'plants' => 'planttbl', 'systems' => 'systtbl'][$tab] }}">
                <thead>
                    <tr class="text-left">
                        @foreach ($columns as $col)
                            {{-- EVERY heading takes the cell's alignment, so a
                                 column's label cannot float away from the
                                 values under it. Measured in the mockup: the
                                 Plants table's `SYSTEMS` header is `left` and
                                 its figures are `left` too — the mockup's
                                 `.plants-tbl … .num{right}` rule never applies
                                 to this table, which is `class="tbl"`. Our
                                 app right-aligned the header and left the cell,
                                 which is what the two screenshots showed. --}}
                            <th class="font-semibold">{{ $col }}</th>
                        @endforeach
                        {{-- the mockup's action column carries NO heading
                             (master.html:1148 `<th style="width:160px"></th>`) —
                             every row's buttons say what they do, and a column
                             label above them was a fifth short word competing
                             with the four that matter. Kept for a screen reader
                             only, since a header row of six with one silent
                             cell reads as a broken table. --}}
                        <th class="font-semibold"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        {{-- `data-row` is the row's identity for tests and for any
                             future script: the styling classes moved into `.mtbl`
                             (app.css), so there is no longer a class to count --}}
                        <tr data-row data-id="{{ $row->id }}">
                            @include('engineer._row-' . $tab, ['row' => $row])
                            <td class="text-right">
                            {{-- the action cell keeps its four buttons on ONE
                                 line, whatever the column measures. At 928px
                                 the four 30px buttons plus gaps (142px) exceed
                                 the 148px column once padding is taken, and
                                 without `flex-nowrap` + `shrink-0` the last
                                 one wrapped under the others and its label was
                                 cut to "Syst". The mockup's `.rowact` is the
                                 same `display:flex; gap:6px; white-space:
                                 nowrap` — it overflows its declared 160px and
                                 stays whole rather than shortening. --}}
                            <div class="flex flex-nowrap items-center justify-end gap-1.5">
                                    @if ($tab === 'chemicals')
                                        {{-- The mockup's chemical row carries TWO controls
                                             in one action cell (master.html:1451-1455):
                                             `View plants` — replaced by the `None` tag when
                                             nothing doses the name — AND `Delete`, always.
                                             The earlier build read that pair as "Delete while
                                             nothing doses it", so 375 of 376 rows lost their
                                             delete button and the one dosed name showed only
                                             the panel. The tag replaces VIEW, not Delete.

                                             No Edit on this tab: a name, its unit and its
                                             programs belong to the picker. --}}
                                        @if ((int) $row->plants_using === 0)
                                            <span class="badge bg-surface text-faint ring-1 ring-dashed ring-rule">None</span>
                                        @else
                                            <a href="{{ $base(['view' => $row->id]) }}" class="rowbtn txt">View plants</a>
                                        @endif
                                        <form method="POST" action="{{ route('engineer.master.destroy', ['entity' => $tab, 'id' => $row->id]) }}"
                                              data-confirm="Delete this chemical?"
                                              data-confirm-name="{{ $rowName($row) }}">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="rowbtn" data-act="delete" aria-label="Delete" title="Delete">
                                                <x-icon name="trash" class="h-4 w-4" />
                                            </button>
                                        </form>
                                    @else
                                        <a href="{{ $base(['edit' => $row->id]) }}" class="rowbtn" aria-label="Edit" title="Edit">
                                            <x-icon name="edit" class="h-4 w-4" />
                                        </a>
                                        {{-- NO View on the Customers tab. The mockup's
                                             customer row offers Edit · Plants · Delete and
                                             nothing else (master.html:1281): the row already
                                             prints every field the record holds, so a read-only
                                             panel beside it answered the same question twice.
                                             The other two tabs keep it — a plant and a system
                                             both carry more than their row can print. --}}
                                        @if ($tab !== 'customers')
                                            <a href="{{ $base(['view' => $row->id]) }}" class="rowbtn" aria-label="View" title="View">
                                                <x-icon name="eye" class="h-4 w-4" />
                                            </a>
                                        @endif
                                        {{-- the child list, opened in place so the reader
                                             keeps their row: "what is at this site?" is a
                                             question about the row they are on, not about
                                             the next screen (mockup master.html:2653, 2751). --}}
                                        @if ($tab === 'customers')
                                            <a href="{{ $base(['plants_of' => $row->id]) }}" class="rowbtn txt" aria-label="Plants" title="Plants">Plants</a>
                                        @elseif ($tab === 'plants')
                                            <a href="{{ $base(['systems_of' => $row->id]) }}" class="rowbtn txt" aria-label="Systems" title="Systems">Systems</a>
                                        @endif
                                    @endif
                                    {{-- Delete is NOT offered on the catalogue: the
                                         mockup's chemical row carries only "View plants"
                                         (master.html:1195), because a name is reference
                                         data a system picks — removing it from under a
                                         running system is a decision the app does not put
                                         one click away. The route still exists for an
                                         explicit request. --}}
                                    @if ($tab !== 'chemicals')
                                    <form method="POST" action="{{ route('engineer.master.destroy', ['entity' => $tab, 'id' => $row->id]) }}"
                                          data-confirm="Delete this {{ substr($tab, 0, -1) }}?"
                                          data-confirm-name="{{ $rowName($row) }}"
                                          data-confirm-body="{{ $cascade($row) ? ' Its ' . $cascade($row) . ' go with it.' : '' }}"
                                          data-confirm-yes="Delete {{ substr($tab, 0, -1) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rowbtn" data-act="delete" aria-label="Delete" title="Delete">
                                            <x-icon name="trash" class="h-4 w-4" />
                                        </button>
                                    </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        {{-- The mockup's own empty state (master.html:1794-1803,
                             `.emptymsg` in _ui.css:401-403): a 14px bold line
                             naming what is missing, a 12.5px line saying what to
                             do about it, then the way back. "No result" alone
                             reads as a broken page. --}}
                        <tr><td colspan="{{ count($columns) + 1 }}" class="py-6 text-center">
                            <div class="flex flex-col gap-[3px]">
                                <b class="text-[14px] font-semibold text-ink">
                                    @if ($q !== '' && $filter !== '')
                                        No records matching “{{ $q }}” in {{ strtolower($filterLabel) }} {{ $filter }}
                                    @elseif ($filter !== '')
                                        No records in {{ strtolower($filterLabel) }} {{ $filter }}
                                    @elseif ($q !== '')
                                        No records matching “{{ $q }}”
                                    @else
                                        No records yet
                                    @endif
                                </b>
                                <span class="text-[12.5px] text-muted">
                                    @if ($q !== '' || $filter !== '')
                                        Nothing is filed under it yet. Choose another {{ strtolower($filterLabel) }} or clear the filter to see the rest.
                                    @else
                                        Nothing has been added to this list yet. Use Add to create the first one.
                                    @endif
                                </span>
                                @if ($q !== '' || $filter !== '')
                                    <a href="{{ route('engineer.master', ['tab' => $tab]) }}"
                                       class="mt-1 self-center text-[12.5px] font-semibold text-brand-deep no-underline hover:underline">Clear the filter</a>
                                @endif
                            </div>
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-rule pt-4 text-[13px] text-muted">
            {{-- the mockup ends the sentence with what is being counted —
                 "of 9 chemicals", not a bare number: a reader who lands mid-page
                 still knows which list the 376 belongs to --}}
            <span class="whitespace-nowrap">
                {{-- The mockup's pager has two shapes (master.html:1745-1762):
                     "Showing 1–6 of 161 customers" for a page with rows, and
                     "Nothing to show" when there are none. A zero-to-zero
                     range ("Showing 0–0 of 0") is a range between nothing and
                     nothing, which reads as an error rather than an empty
                     list. --}}
                @if ($rows->total() === 0)
                    Nothing to show
                @else
                    Showing {{ $rows->firstItem() }}–{{ $rows->lastItem() }} of {{ $rows->total() }} {{ strtolower($tabsMeta[$tab]['label']) }}
                @endif
            </span>
            {{-- the mockup's pager: square page numbers with the current one filled
                 blue, and a chevron either side. A WINDOW of pages, not all of them —
                 376 names is 16 pages, and sixteen buttons pushed the card into a
                 scrollbar. First and last stay reachable; the gap is an ellipsis. --}}
            @if ($rows->lastPage() > 1)
                @php
                    $cur = $rows->currentPage();
                    $last = $rows->lastPage();
                    /* five slots around the current page, clamped to the ends */
                    $from = max(1, min($cur - 2, $last - 4));
                    $to = min($last, max($cur + 2, 5));
                @endphp
                <nav class="flex shrink-0 items-center gap-1" aria-label="Pagination">
                    {{-- The mockup's pager is scenery (`aria-hidden`, "_ui.css") and
                         a disabled arrow is NOT a link: `href="#"` made it jump to
                         the top of the page on click, and its `pgbtn` styling
                         invites exactly that click. A disabled arrow prints as a
                         span so there is nothing to follow. --}}
                    @if ($rows->onFirstPage())
                        <span class="pgbtn pointer-events-none opacity-40" aria-disabled="true" aria-label="Previous page">
                            <x-icon name="chevron" class="h-3.5 w-3.5 rotate-180" />
                        </span>
                    @else
                        <a href="{{ $rows->previousPageUrl() }}" class="pgbtn" aria-label="Previous page">
                            <x-icon name="chevron" class="h-3.5 w-3.5 rotate-180" />
                        </a>
                    @endif

                    @if ($from > 1)
                        <a href="{{ $rows->url(1) }}" class="pgbtn tabular-nums">1</a>
                        @if ($from > 2)
                            <span class="pgdots" aria-hidden="true">…</span>
                        @endif
                    @endif

                    @foreach (range($from, $to) as $page)
                        <a href="{{ $rows->url($page) }}"
                           class="pgbtn tabular-nums {{ $page === $cur ? 'on' : '' }}"
                           @if ($page === $cur) aria-current="page" @endif>{{ $page }}</a>
                    @endforeach

                    @if ($to < $last)
                        @if ($to < $last - 1)
                            <span class="pgdots" aria-hidden="true">…</span>
                        @endif
                        <a href="{{ $rows->url($last) }}" class="pgbtn tabular-nums">{{ $last }}</a>
                    @endif

                    @if ($rows->hasMorePages())
                        <a href="{{ $rows->nextPageUrl() }}" class="pgbtn" aria-label="Next page">
                            <x-icon name="chevron" class="h-3.5 w-3.5" />
                        </a>
                    @else
                        <span class="pgbtn pointer-events-none opacity-40" aria-disabled="true" aria-label="Next page">
                            <x-icon name="chevron" class="h-3.5 w-3.5" />
                        </span>
                    @endif
                </nav>
            @endif
        </div>
    </section>
</div>
