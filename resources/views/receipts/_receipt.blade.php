<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>{{ $receipt->receipt_code }}</title>
@php
    $c = $theme['color'];
    $h = $theme['headingColor'] ?? $theme['color'];
    $ink = '#1e2a78';
    $amountText = $figures.' : '.$koboPart;
@endphp
<style>
    @page { margin: 14pt 16pt; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #1f2937; }
    table { width: 100%; border-collapse: collapse; }
    td { vertical-align: middle; }
    .outer { border: 1pt solid #d1d5db; border-radius: 8pt; padding: 8pt 10pt 10pt; }
    .logo { width: 48pt; height: 48pt; border: 1pt dashed {{ $c }}; border-radius: 26pt; text-align: center; color: {{ $c }}; font-size: 7pt; font-weight: bold; padding-top: 21pt; }
    .hname { font-size: 12.5pt; font-weight: bold; color: {{ $h }}; text-align: center; line-height: 1.25; }
    .hsub { font-size: 8pt; font-weight: bold; color: {{ $h }}; text-align: center; margin-top: 2pt; line-height: 1.3; }
    .upper { text-transform: uppercase; }
    .pill { background: {{ $c }}; color: #ffffff; font-weight: bold; font-size: 9.5pt; text-align: center; border-radius: 12pt; padding: 4pt 0; }
    .no { color: #b91c1c; font-weight: bold; font-size: 10pt; text-align: right; }
    .pub { font-size: 7.5pt; line-height: 1.3; }
    .inner { border: 1.5pt solid {{ $c }}; border-radius: 8pt; padding: 4pt 12pt 10pt; margin-top: 4pt; }
    .tr { font-size: 7.5pt; color: #6b7280; text-align: right; }
    .lab { width: 86pt; white-space: nowrap; font-size: 9pt; padding-top: 6pt; }
    .val { border-bottom: 1pt solid {{ $c }}; font-style: italic; color: {{ $ink }}; font-size: 9.5pt; padding: 6pt 4pt 1pt; }
    .stamp { width: 44pt; border: 2pt solid #15803d; color: #15803d; font-weight: bold; font-style: italic; font-size: 12pt; text-align: center; border-radius: 5pt; margin: 0 auto; transform: rotate(-7deg); }
    .sym { background: {{ $c }}; color: #ffffff; font-weight: bold; font-size: 13pt; text-align: center; width: 24pt; }
    .amt { border: 1.5pt solid {{ $c }}; font-style: italic; color: {{ $ink }}; font-size: 14pt; text-align: center; padding: 5pt 4pt; }
    .tot { border: 1.5pt solid {{ $c }}; border-radius: 8pt; padding: 6pt 10pt; font-weight: bold; }
    .tot .ink { font-style: italic; font-weight: normal; color: {{ $ink }}; font-size: 12pt; }
    .sigline { border-top: 1pt solid {{ $c }}; color: {{ $c }}; font-weight: bold; font-size: 8pt; text-align: center; padding-top: 2pt; }
    .small { font-size: 7.5pt; color: #6b7280; }
</style>
</head>
<body>
<div class="outer">

    <table>
        <tr>
            <td style="width: 56pt">
                @if ($theme['logos'] ?? true)
                    @if ($logo)<img src="{{ $logo }}" style="height: 50pt">@else<div class="logo">LOGO</div>@endif
                @endif
            </td>
            <td>
                <div class="hname {{ ($theme['headingCase'] ?? 'upper') === 'upper' ? 'upper' : '' }}">{{ $body->name }}</div>
                @if (! empty($theme['subtitle']))
                    <div class="hsub">{{ $theme['subtitle'] }}</div>
                @elseif (empty($theme['publication']))
                    <div class="hsub {{ ! empty($theme['addressUpper']) ? 'upper' : '' }}">{!! nl2br(e($body->address)) !!}</div>
                @endif
            </td>
            <td style="width: 56pt; text-align: right">
                @if ($theme['logos'] ?? true)
                    @if ($fpiLogo)<img src="{{ $fpiLogo }}" style="height: 50pt">@else<div class="logo" style="margin-left: 8pt">LOGO</div>@endif
                @endif
            </td>
        </tr>
    </table>

    <table style="margin-top: 4pt">
        <tr>
            <td style="width: 34%">
                @if (! empty($theme['publication']))
                    <div class="pub"><strong>Publication Office:</strong><br>{!! nl2br(e($body->address)) !!}</div>
                @endif
            </td>
            <td style="width: 32%"><div class="pill">{{ $theme['title'] }}</div></td>
            <td class="no" style="width: 34%">No. {{ $receipt->receipt_code }}</td>
        </tr>
    </table>

    <div class="inner">
        <table>
            <tr>
                <td class="lab">{{ $theme['dateLabel'] ?? 'Date:' }}</td>
                <td class="val" style="width: 190pt">{{ $date }}</td>
                <td></td>
                <td class="tr">
                    @if ($theme['levelTopRight'] ?? true)Level: {{ $student->level }} · @endif Session: {{ $session->name }}
                </td>
            </tr>
        </table>

        <table>
            <tr><td class="lab">Received from:</td><td class="val">{{ $student->full_name }} ({{ $student->reg_no }})</td></tr>
        </table>

        <table>
            <tr>
                <td class="lab">The sum of:</td>
                <td class="val">{{ $words }}</td>
                <td class="val" style="width: 64pt; text-align: center; padding-top: 3pt"><div class="stamp">PAID</div></td>
            </tr>
        </table>

        @if (! empty($theme['withDepartment']))
            <table>
                <tr><td class="lab">Level/Department:</td><td class="val">{{ $student->level }} {{ config('fees.department') }}</td></tr>
            </table>
        @endif

        <table>
            <tr>
                <td class="lab">{{ $theme['purposeLabel'] ?? 'Being payment for:' }}</td>
                <td class="val">{{ $theme['purpose'] ?? $fee->name.' ('.$session->name.' session)' }}</td>
            </tr>
        </table>

        <table style="margin-top: 12pt">
            <tr>
                @foreach ($theme['bottom'] as $cell)
                    @if (str_starts_with($cell, 'sig'))
                        @php($sig = $signatures[(int) substr($cell, 3)] ?? null)
                        <td style="width: {{ $theme['widths'][$loop->index] }}%; padding: 0 6pt">
                            @if ($sig)
                                @if ($sig['image'])<img src="{{ $sig['image'] }}" style="height: 28pt">@else<div style="height: 28pt"></div>@endif
                                <div class="sigline">{{ $sig['title'] }}</div>
                                @if ($sig['name'])<div class="small" style="text-align: center">{{ $sig['name'] }}</div>@endif
                            @endif
                        </td>
                    @elseif ($cell === 'amount')
                        <td style="width: {{ $theme['widths'][$loop->index] }}%; padding: 0 6pt">
                            @if (($theme['amountStyle'] ?? 'boxed') === 'total')
                                <div class="tot">Total &nbsp;<span class="ink">₦ {{ $amountText }}{{ $theme['koboSuffix'] ?? '' }}</span></div>
                                @if (! empty($theme['note']))<div class="small" style="margin-top: 3pt">{{ $theme['note'] }}</div>@endif
                            @else
                                <table>
                                    <tr>
                                        <td class="sym">₦</td>
                                        <td class="amt">{{ $amountText }}</td>
                                        @if (! empty($theme['koboSuffix']))<td class="sym">K</td>@endif
                                    </tr>
                                </table>
                            @endif
                        </td>
                    @else
                        <td style="width: {{ $theme['widths'][$loop->index] }}%; text-align: center">
                            <img src="{{ $qr }}" style="width: 58pt; height: 58pt">
                            <div class="small" style="font-style: italic">Scan to verify</div>
                        </td>
                    @endif
                @endforeach
            </tr>
        </table>
    </div>

</div>
</body>
</html>
