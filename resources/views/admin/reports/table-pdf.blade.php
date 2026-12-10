<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
    @page { margin: 28pt 24pt; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8pt; color: #111; }
    h1 { font-size: 13pt; margin: 0 0 3pt 0; color: #1f3a5f; }
    .sub { color: #444; margin-bottom: 6pt; }
    .totals { margin-bottom: 8pt; }
    .totals span { margin-right: 14pt; font-weight: bold; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #1f3a5f; color: #ffffff; text-align: left; font-size: 7.5pt; }
    th, td { border: 0.5pt solid #c9d6e6; padding: 3pt 4pt; vertical-align: top; }
    tbody tr:nth-child(even) td { background: #f5f7fa; }
</style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <div class="sub">{{ $subtitle }}</div>
    <div class="totals">
        @foreach ($totals as $label => $value)<span>{{ $label }}: {{ $value }}</span>@endforeach
    </div>
    <table>
        <thead><tr>@foreach ($headings as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse ($rows as $row)
            <tr>
                @foreach ($row as $i => $cell)
                    <td>{{ is_float($cell) ? number_format($cell, 2) : $cell }}</td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($headings) }}">No rows.</td></tr>
        @endforelse
        </tbody>
    </table>
</body>
</html>
