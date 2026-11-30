<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report['overview']['project_name'] }} analysis</title>
    <style>
        @page { margin: 12mm; }
        body { color: #111827; font-family: DejaVu Sans, sans-serif; font-size: 11px; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        h2 { font-size: 13px; margin: 16px 0 6px; }
        p { margin: 0 0 8px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        th, td { border: 1px solid #d1d5db; padding: 4px 6px; text-align: left; vertical-align: top; }
        th { background: #f3f4f6; }
        .muted { color: #4b5563; }
    </style>
</head>
<body>
    <h1>{{ $report['overview']['project_name'] }}</h1>
    <p class="muted">{{ $report['overview']['project_number'] }} · {{ $report['overview']['takeoff'] }}</p>
    <table>
        <tr><th>Customer</th><td>{{ $report['overview']['customer'] }}</td><th>Location</th><td>{{ $report['overview']['location'] }}</td></tr>
        <tr><th>Architect</th><td>{{ $report['overview']['architect'] }}</td><th>Drawing issue date</th><td>{{ $report['overview']['issue_date'] }}</td></tr>
        <tr><th>Bid due date</th><td>{{ $report['overview']['bid_due_date'] }}</td><th>Status</th><td>{{ $report['overview']['status'] }}</td></tr>
        <tr><th>Documents</th><td>{{ $report['overview']['documents'] }}</td><th>Sheets</th><td>{{ $report['overview']['sheets'] }}</td></tr>
    </table>
    <h2>Analysis notes</h2>
    <p>{{ $report['summary_text'] }}</p>
    @foreach ($report['notes'] as $note)
        <p>{{ $note }}</p>
    @endforeach
    <h2>Door quantity</h2>
    <table>
        <tr>
            <th>Openings</th><th>Leaves</th><th>Single</th><th>Double</th><th>Coiling</th><th>Fire-rated</th><th>Missing</th>
        </tr>
        <tr>
            <td>{{ $report['quantity']['openings'] }}</td>
            <td>{{ $report['quantity']['leaves'] }}</td>
            <td>{{ $report['quantity']['single'] }}</td>
            <td>{{ $report['quantity']['double'] }}</td>
            <td>{{ $report['quantity']['coiling'] }}</td>
            <td>{{ $report['quantity']['fire_rated'] }}</td>
            <td>{{ $report['quantity']['incomplete'] }}</td>
        </tr>
    </table>
    <h2>Door schedule</h2>
    <table>
        <tr><th>Opening</th><th>Drawing</th><th>Page</th><th>Size</th><th>Material</th><th>Fire</th><th>Hardware</th><th>Spec</th></tr>
        @forelse ($report['doors'] as $door)
            <tr>
                <td>{{ $door['door_number'] }}</td>
                <td>{{ $door['drawing_number'] }}</td>
                <td>{{ $door['page'] }}</td>
                <td>{{ $door['opening_width'] }} × {{ $door['height'] }}</td>
                <td>{{ $door['door_material'] }}</td>
                <td>{{ $door['fire_rating'] }}</td>
                <td>{{ $door['hardware_set'] }}</td>
                <td>{{ $door['specification_section'] }}</td>
            </tr>
        @empty
            <tr><td colspan="8">No door schedule has been read.</td></tr>
        @endforelse
    </table>
    <h2>Material breakdown</h2>
    <table>
        <tr><th>Material</th><th>Type</th><th>Openings</th><th>Leaves</th></tr>
        @forelse ($report['materials'] as $group)
            <tr><td>{{ $group['material'] }}</td><td>{{ $group['type'] }}</td><td>{{ $group['openings'] }}</td><td>{{ $group['leaves'] }}</td></tr>
        @empty
            <tr><td colspan="4">No materials were read.</td></tr>
        @endforelse
    </table>
    <h2>Specialty doors</h2>
    <p>Stainless {{ $report['specialty']['stainless_steel'] }} · Hollow metal {{ $report['specialty']['hollow_metal'] }} · Aluminum {{ $report['specialty']['aluminum'] }} · Blast {{ $report['specialty']['blast'] }} · Watertight {{ $report['specialty']['watertight'] }} · Coiling {{ $report['specialty']['coiling'] }} · Other {{ $report['specialty']['other_specialty'] }}</p>
    <h2>Missing information</h2>
    <table>
        <tr><th>Opening</th><th>Page</th><th>Missing</th></tr>
        @forelse ($report['missing'] as $door)
            <tr><td>{{ $door['door_number'] }}</td><td>{{ $door['page'] }}</td><td>{{ implode(', ', $door['missing_fields']) }}</td></tr>
        @empty
            <tr><td colspan="3">No missing schedule fields.</td></tr>
        @endforelse
    </table>
    <h2>Drawing references</h2>
    <table>
        <tr><th>Drawing</th><th>Page</th><th>Title</th><th>Document</th></tr>
        @forelse ($report['sheets'] as $sheet)
            <tr><td>{{ $sheet['drawing_number'] }}</td><td>{{ $sheet['page'] }}</td><td>{{ $sheet['sheet_title'] }}</td><td>{{ $sheet['document'] }}</td></tr>
        @empty
            <tr><td colspan="4">No sheets have been read.</td></tr>
        @endforelse
    </table>
    <h2>Discrepancies</h2>
    <table>
        <tr><th>Opening</th><th>Severity</th><th>Description</th><th>Action</th></tr>
        @forelse ($report['discrepancies'] as $row)
            <tr><td>{{ $row['door_number'] }}</td><td>{{ $row['severity'] }}</td><td>{{ $row['description'] }}</td><td>{{ $row['recommended_action'] }}</td></tr>
        @empty
            <tr><td colspan="4">No cross-check discrepancies.</td></tr>
        @endforelse
    </table>
</body>
</html>
