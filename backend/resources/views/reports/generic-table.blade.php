<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    {{--
        A print-ready page rather than a server-made PDF: with thousands of
        rows dompdf needed minutes and gigabytes of memory, while the browser
        lays this out instantly and its print dialog offers Print and Save as PDF.
    --}}
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        * { box-sizing: border-box; }
        body { font-family: "Segoe UI", Roboto, Arial, sans-serif; font-size: 12px; color: #1a1a1a; margin: 0; background: #f1f5f9; }
        .toolbar { position: sticky; top: 0; z-index: 10; display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 24px; background: #14532d; color: #fff; }
        .toolbar span { font-size: 13px; opacity: .85; }
        .toolbar button { border: 0; border-radius: 8px; padding: 8px 16px; font-size: 13px; font-weight: 600; cursor: pointer; background: #fff; color: #14532d; }
        .sheet { max-width: 1200px; margin: 20px auto; padding: 28px 32px; background: #fff; border-radius: 10px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        header.report { display: flex; align-items: center; gap: 14px; border-bottom: 2px solid #15803d; padding-bottom: 12px; }
        header.report img { height: 52px; width: auto; }
        h1 { font-size: 18px; margin: 0; }
        .org { font-size: 11px; color: #555; margin: 2px 0 0; }
        .muted { color: #666; }
        .meta { margin: 10px 0 0; font-size: 11px; }
        table { width: 100%; border-collapse: collapse; margin-top: 14px; }
        th, td { border: 1px solid #d4d4d4; padding: 5px 7px; word-break: normal; overflow-wrap: normal; hyphens: none; text-align: left; font-size: 11px; vertical-align: top; }
        th { background: #f0fdf4; color: #14532d; }
        tbody tr:nth-child(even) td { background: #fafafa; }
        /* Wide reports (e.g. the 20-column RP evaluation): smaller text so every column fits a landscape page. */
        table.wide th, table.wide td { font-size: 8.5px; padding: 3px 4px; }
        table.wide td.short { white-space: nowrap; }
        table.wide td.long { min-width: 110px; }
        table.wide th { font-size: 8px; }
        .sheet.wide { max-width: none; margin: 20px 16px; }
        thead { display: table-header-group; } /* repeat the header on every printed page */
        tr { break-inside: avoid; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { max-width: none; margin: 0; padding: 0; box-shadow: none; border-radius: 0; }
            th { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <span>{{ $title }} &middot; {{ number_format(count($rows)) }} record{{ count($rows) === 1 ? '' : 's' }}</span>
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
    </div>

    @php $wide = count($headers) > 12; @endphp
    <div @class(['sheet', 'wide' => $wide])>
        <header class="report">
            @if ($logo)
                <img src="{{ $logo }}" alt="">
            @endif
            <div>
                <h1>{{ $title }}</h1>
                <p class="org">Agricultural Training Institute &ndash; Regional Training Center XIII &middot; Digital Trainee Tracker</p>
            </div>
        </header>

        <p class="meta muted">
            Generated {{ now()->format('F j, Y g:i A') }} &middot; {{ number_format(count($rows)) }} record{{ count($rows) === 1 ? '' : 's' }}
            &middot; <strong>Filters:</strong> {{ ! empty($filters) ? implode(' · ', $filters) : 'none (all records)' }}
        </p>
        @if (! empty($note))
            <p class="meta" style="background:#fef3c7;border:1px solid #fcd34d;border-radius:6px;padding:8px 10px;color:#78350f">{{ $note }}</p>
        @endif

        <table @class(['wide' => $wide])>
            <thead>
                <tr>
                    @foreach ($headers as $head)
                        <th>{{ $head }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        @foreach ($row as $cell)
                            @php $len = mb_strlen((string) $cell); @endphp
                            <td @class(['short' => $wide && $len <= 10, 'long' => $wide && $len > 40])>{{ $cell }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($headers) }}" class="muted">No records found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</body>
</html>
