@extends('layouts.app')
@section('title', 'Import students · Departmental Fee Payment Portal')
@section('main_class', 'wide')
@section('content')
<h1>Import student list</h1>

<form method="post" action="{{ route('admin.students.import.preview') }}" enctype="multipart/form-data">
    @csrf
    <div class="dropzone">
        <div class="strong" style="color: var(--navy)">Drop a CSV / XLSX file here, or browse</div>
        <p class="muted" style="margin: .3rem 0 .6rem">Required columns: reg_no, full_name, level, phone · Optional: email</p>
        <input id="file" type="file" name="file" accept=".csv,.xlsx" required aria-label="CSV or XLSX file">
        @error('file')<p class="error">{{ $message }}</p>@enderror
    </div>
    <p class="muted" style="margin-top: -.4rem">Phone is what students use to activate, so it must be right. Existing students are never overwritten.</p>
    <button>Check file</button>
</form>

@if ($preview)
    <p style="margin: 1.2rem 0 .6rem">
        <span class="pill-ok">{{ count($preview['valid']) }} valid</span>
        <span class="pill-bad">{{ count($preview['errors']) }} {{ count($preview['errors']) === 1 ? 'error' : 'errors' }}</span>
        <span class="muted">&nbsp; File: {{ $filename }} · {{ $preview['total'] }} rows checked</span>
    </p>

    @php($rows = collect($preview['valid'])->map(fn ($r) => $r + ['message' => null])->concat($preview['errors'])->sortBy('row')->values())
    <div class="table-wrap">
    <table>
        <thead><tr><th>Row</th><th>Reg. no.</th><th>Full name</th><th>Level</th><th>Phone</th><th>Result</th></tr></thead>
        <tbody>
        @foreach ($rows->take(200) as $r)
            <tr class="{{ $r['message'] ? 'row-bad' : '' }}">
                <td>{{ $r['row'] }}</td>
                <td>{{ $r['reg_no'] }}</td>
                <td>{{ $r['full_name'] }}</td>
                <td>{{ $r['level'] }}</td>
                <td>{{ $r['phone'] }}</td>
                <td>
                    @if ($r['message'])
                        <strong style="color: var(--red)">✗ {{ $r['message'] }}</strong>
                    @else
                        <strong style="color: var(--green)">✓ valid</strong>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @if ($rows->count() > 200)
        <p class="muted">Showing the first 200 of {{ $rows->count() }} rows. The error report has every rejected row.</p>
    @endif

    <div class="toolbar" style="margin-top: 1rem">
        @if ($preview['valid'])
            <form method="post" action="{{ route('admin.students.import.confirm') }}">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <button class="btn green">Import {{ count($preview['valid']) }} valid {{ count($preview['valid']) === 1 ? 'row' : 'rows' }}</button>
            </form>
        @endif
        @if ($preview['errors'])
            <a class="btn secondary" href="{{ route('admin.students.import.errors', $token) }}">Download error report</a>
        @endif
    </div>
    <p class="muted" style="font-style: italic">Existing students are never overwritten silently.</p>
@endif
@endsection
