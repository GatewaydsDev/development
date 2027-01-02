<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 16mm 14mm 16mm; }
        * { box-sizing: border-box; }
        html, body {
            margin: 0;
            padding: 0;
            color: #111827;
            background: {{ $mode === 'pdf' ? '#ffffff' : '#f3f4f6' }};
            font-family: DejaVu Sans, Calibri, Arial, sans-serif;
        }
        .toolbar { display: none; }
        .page { background: #ffffff; }
        .hero {
            background: {{ $c['header_bg'] }};
            color: {{ $c['header_text'] }};
            padding: 22px 24px 20px;
        }
        .hero-table, .stats, .lines, .totals { width: 100%; border-collapse: collapse; }
        .hero-table td { vertical-align: middle; }
        .logo { max-height: 72px; max-width: 72px; display: block; background: transparent; }
        .eyebrow {
            margin: 0 0 4px;
            font-size: 10px;
            letter-spacing: 1.6px;
            text-transform: uppercase;
            color: {{ $c['header_muted'] }};
        }
        .hero h1 { margin: 0; font-size: 26px; line-height: 1.15; }
        .hero-meta { margin: 6px 0 0; font-size: 11px; color: {{ $c['header_soft'] }}; }
        .hero-right { text-align: right; }
        .hero-year { margin: 0; font-size: 22px; font-weight: 700; color: {{ $c['header_year'] }}; }
        .hero-label {
            margin: 4px 0 0;
            font-size: 10px;
            letter-spacing: 1.4px;
            text-transform: uppercase;
            color: {{ $c['header_muted'] }};
        }
        .accent { height: 6px; background: {{ $c['accent'] }}; }
        .body { padding: 18px 24px 22px; }
        .stats { margin-bottom: 16px; }
        .stats td {
            width: 33.33%;
            padding: 10px 12px;
            background: {{ $c['highlight_bg'] }};
            border: 1px solid {{ $c['highlight_border'] }};
            vertical-align: top;
        }
        .stat-value { display: block; font-size: 14px; font-weight: 700; color: {{ $c['brand'] }}; }
        .stat-label {
            display: block;
            margin-top: 3px;
            font-size: 9px;
            letter-spacing: 1px;
            text-transform: uppercase;
            color: {{ $c['brand_mid'] }};
        }
        h2 { margin: 18px 0 8px; font-size: 16px; color: {{ $c['brand'] }}; }
        h3 { margin: 14px 0 6px; font-size: 13px; color: {{ $c['brand_mid'] }}; }
        .notes { margin: 0 0 10px; color: #4b5563; font-size: 12px; }
        .lines { margin-bottom: 8px; }
        .lines th, .lines td, .totals td {
            border: 1px solid #d1d5db;
            padding: 6px 8px;
            font-size: 11px;
            text-align: left;
        }
        .lines th { background: {{ $c['highlight_bg'] }}; color: {{ $c['brand'] }}; }
        .right { text-align: right; }
        .totals { margin: 8px 0 16px; }
        .totals .total { font-weight: 700; background: {{ $c['highlight_bg'] }}; }
        .muted { color: #6b7280; }
        .footnote {
            margin-top: 18px;
            padding-top: 10px;
            border-top: 1px solid #d1d5db;
            font-size: 9px;
            color: #6b7280;
        }
        @media screen {
            @if ($mode === 'print')
            .toolbar {
                display: block;
                position: sticky;
                top: 0;
                z-index: 20;
                background: {{ $c['toolbar_bg'] }};
                color: {{ $c['header_text'] }};
                padding: 12px 20px;
                box-shadow: 0 8px 24px rgba(6, 78, 59, 0.18);
            }
            .toolbar-inner {
                width: min(100% - 1rem, 1120px);
                margin: 0 auto;
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 16px;
            }
            .toolbar p { margin: 0; font-size: 13px; }
            .toolbar strong { display: block; font-size: 15px; }
            .actions { display: flex; flex-wrap: wrap; gap: 8px; }
            .actions a, .actions button {
                appearance: none;
                border: 0;
                border-radius: 999px;
                padding: 9px 14px;
                font: inherit;
                font-size: 13px;
                font-weight: 600;
                text-decoration: none;
                cursor: pointer;
                color: {{ $c['title'] }};
                background: {{ $c['highlight_bg'] }};
            }
            .actions .primary { color: {{ $c['title'] }}; background: {{ $c['button'] }}; }
            .page {
                width: min(100% - 1.5rem, 1120px);
                margin: 24px auto 40px;
                overflow: hidden;
                border-radius: 20px;
                box-shadow: 0 24px 60px rgba(15, 23, 42, 0.14);
            }
            @endif
        }
        @media print {
            html, body { background: #ffffff; }
            .toolbar { display: none !important; }
            .page { margin: 0; box-shadow: none; border-radius: 0; }
        }
    </style>
</head>
<body>
    @if ($mode === 'print')
        <div class="toolbar">
            <div class="toolbar-inner">
                <p>
                    <strong>{{ $project->name }} installation estimate</strong>
                    Print-ready estimate for this project.
                </p>
                <div class="actions">
                    <a href="{{ $showUrl }}">Back to project</a>
                    <a href="{{ $pdfUrl }}">Download PDF</a>
                    <a href="{{ $csvUrl }}">Download CSV</a>
                    <button class="primary" type="button" onclick="window.print()">Print estimate</button>
                </div>
            </div>
        </div>
    @endif

    <div class="page">
        <div class="hero">
            <table class="hero-table">
                <tr>
                    <td>
                        @if ($logoPath)
                            <img class="logo" src="{{ $logoPath }}" alt="{{ $companyName }}">
                        @else
                            <p class="eyebrow">{{ $companyName }}</p>
                        @endif
                        <p class="eyebrow" style="margin-top: 10px;">{{ $companyName }}</p>
                        <h1>Installation estimate</h1>
                        <p class="hero-meta">
                            Generated {{ $generatedAt->format('F j, Y') }}
                            @if ($generatedBy)
                                · Prepared by {{ $generatedBy }}
                            @endif
                        </p>
                    </td>
                    <td class="hero-right" style="width: 180px;">
                        <p class="hero-year">{{ $year }}</p>
                        <p class="hero-label">Estimate</p>
                    </td>
                </tr>
            </table>
        </div>
        <div class="accent"></div>
        <div class="body">
            <table class="stats">
                <tr>
                    <td>
                        <span class="stat-value">{{ $project->project_number ?: '—' }}</span>
                        <span class="stat-label">Project number</span>
                    </td>
                    <td>
                        <span class="stat-value">{{ $project->name }}</span>
                        <span class="stat-label">Project</span>
                    </td>
                    <td>
                        <span class="stat-value">${{ number_format($project_total, 2) }}</span>
                        <span class="stat-label">Project total</span>
                    </td>
                </tr>
            </table>

            @forelse ($packages as $package)
                <h2>{{ $package['name'] }} · {{ $package['status_label'] }}</h2>
                @if ($package['notes'])
                    <p class="notes">{{ $package['notes'] }}</p>
                @endif

                @foreach ($package['sections'] as $section)
                    <h3>{{ $section['label'] }}</h3>
                    <table class="lines">
                        <thead>
                            <tr>
                                <th>Description</th>
                                <th class="right">Qty</th>
                                <th class="right">Quantity</th>
                                <th>Rate type</th>
                                <th class="right">Rate</th>
                                <th>Extra</th>
                                <th class="right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($section['lines'] as $line)
                                <tr>
                                    <td>{{ $line['detail']['description'] }}</td>
                                    <td class="right">{{ $line['detail']['qty'] }}</td>
                                    <td class="right">{{ $line['detail']['quantity'] }} {{ $line['detail']['quantity_unit'] }}</td>
                                    <td>{{ $line['detail']['rate_type'] }}</td>
                                    <td class="right">{{ $line['detail']['rate'] }}</td>
                                    <td>{{ $line['detail']['extra'] ?: '—' }}</td>
                                    <td class="right">${{ number_format($line['subtotal'], 2) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="muted">No {{ strtolower($section['label']) }} lines.</td>
                                </tr>
                            @endforelse
                            <tr>
                                <td colspan="6">{{ $section['label'] }} total</td>
                                <td class="right">${{ number_format($section['total'], 2) }}</td>
                            </tr>
                        </tbody>
                    </table>
                @endforeach

                <table class="totals">
                    @if ($package['contingency_enabled'])
                        <tr>
                            <td>Contingency {{ number_format($package['contingency_percent'], 2) }}%</td>
                            <td class="right">${{ number_format($package['totals']['contingency'], 2) }}</td>
                        </tr>
                    @endif
                    @if ($package['overhead_enabled'])
                        <tr>
                            <td>Overhead &amp; profit {{ number_format($package['overhead_percent'], 2) }}%</td>
                            <td class="right">${{ number_format($package['totals']['overhead'], 2) }}</td>
                        </tr>
                    @endif
                    <tr class="total">
                        <td>Package grand total</td>
                        <td class="right">${{ number_format($package['totals']['grand'], 2) }}</td>
                    </tr>
                </table>
            @empty
                <p class="muted">No estimate packages yet.</p>
            @endforelse

            <p class="footnote">
                {{ $companyName }}
                @if ($companyPhone) · {{ $companyPhone }} @endif
                @if ($companyEmail) · {{ $companyEmail }} @endif
                @if ($companyAddress) · {{ $companyAddress }} @endif
                · Installation estimate
            </p>
        </div>
    </div>
</body>
</html>
