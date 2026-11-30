<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $package->title }}</title>
    <style>
        @page { margin: 12mm; }
        body { color: #111827; font-family: DejaVu Sans, sans-serif; font-size: 11px; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        h2 { font-size: 13px; margin: 14px 0 6px; }
        p { margin: 0 0 6px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #d1d5db; padding: 4px 6px; text-align: left; vertical-align: top; }
        th { background: #f3f4f6; }
    </style>
</head>
<body>
    <p>{{ $companyName }}</p>
    <h1>{{ $package->title }}</h1>
    <p>{{ $projectNumber }} {{ $projectName }}</p>
    <p>{{ $projectAddress }}</p>
    @if ($package->notes)
        <p>{{ $package->notes }}</p>
    @endif
    <h2>Openings</h2>
    <table>
        <tr>
            <th>Openings</th><th>Asset IDs</th><th>Qty</th><th>Leaves</th><th>Size</th><th>Material</th><th>Thickness</th><th>Fire</th><th>Hardware</th><th>Frame</th><th>Drawings</th><th>Specification</th>
        </tr>
        @foreach ($package->lines as $line)
            <tr>
                <td>{{ implode(', ', $line->door_numbers ?? []) }}</td>
                <td>{{ implode(', ', $line->asset_ids ?? []) }}</td>
                <td>{{ $line->quantity }}</td>
                <td>{{ $line->leaf_quantity }}</td>
                <td>{{ $line->dimensions }}</td>
                <td>{{ $line->material }}</td>
                <td>{{ $line->thickness }}</td>
                <td>{{ $line->fire_rating }}</td>
                <td>{{ $line->hardware }}</td>
                <td>{{ $line->frame }}</td>
                <td>{{ $line->drawing_references }}</td>
                <td>{{ $line->specification_references }}</td>
            </tr>
        @endforeach
    </table>
    <h2>Unresolved technical questions</h2>
    @forelse ($package->questions ?? [] as $question)
        <p>{{ $question }}</p>
    @empty
        <p>No unresolved questions were recorded for this package.</p>
    @endforelse
</body>
</html>
