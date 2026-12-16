<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, user-scalable=no, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Document</title>
    <style>
        @page {
            size: 612pt 1008pt !important;
            margin: 30px 0; /* top/bottom on every page, incl. continuation pages */
        }

        body {
            margin: 0px;
            font-size: 16px;
            font-family: Arial, sans-serif;
        }

        table {
            width: 100%;
            table-layout: fixed !important;
            border-spacing: 0; /* Removes the cell spacing via CSS */
            border-collapse: collapse; /* Optional - if you don't want to have double border where cells touch */
        }

        table td {
            margin: 0px !important;
            height: 15px !important;
            padding: 1px !important;
            vertical-align: middle !important;
        }

        .center {
            text-align: center;
            vertical-align: middle;
        }

        .bt {
            border-top: 1px solid black;
        }

        .bb {
            border-bottom: 1px solid black;
        }

        .bl {
            border-left: 1px solid black;
        }

        .br {
            border-right: 1px solid black;
        }


        .we-entry td {
            vertical-align: top !important;
        }

        .we-l1, .we-l2, .we-l3, .we-o1, .we-o2 {
            position: relative;
        }

        .we-l1 {
            padding-left: 40px !important;
        }

        .we-l2 {
            padding-left: 55px !important;
        }

        .we-l3 {
            padding-left: 75px !important;
        }

        /* Outline items (A. / 1.): wrapped lines align under the text, not the marker. */
        .we-o1 {
            padding-left: 88px !important;
        }

        .we-o2 {
            padding-left: 116px !important;
        }

        .we-marker {
            position: absolute;
            margin-left: -26px;
        }

        .we-bullet {
            position: absolute;
            margin-left: -13px;
        }

        .we-first {
            padding-top: 16px !important;
        }

        .we-last {
            padding-bottom: 16px !important;
        }

        .we-gap {
            height: 8px !important;
            font-size: 8px;
        }
    </style>
</head>
<body>
<div style="padding:0 10px">
    <div>Attachment to CS Form No. 212</div>
    <table>
        <tr class="center border bt bl br" style="background: gray">
            <td colspan="2" style="font-size: 18.66px;font-weight: bold;color:white">
                <div style="padding: 5px">
                    WORK EXPERIENCE SHEET
                </div>
            </td>
        </tr>
        <tr class="border bt bl br" style="background: silver">
            <td style="width: 20%">
                <strong style="margin-left: 5px">Instructions: </strong>
            </td>
            <td style="font-style: italic">
                1. Include only the work experiences relevant to the position being applied to.
            </td>
        </tr>
        <tr class="bl br" style="background: silver">
            <td colspan="2"></td>
        </tr>
        <tr class="bb bl br" style="background: silver">
            <td></td>
            <td style="font-style: italic">
                2. The duration should include start and finish dates, if known, month in abbreviated form, if known,
                and year
                in full. For the current position, use the word Present, e.g., 1998-Present. Work experience should be
                listed
                from most recent first
            </td>
        </tr>
    </table>
    {{-- One row per line (not one row per entry) so dompdf can break long
         entries across pages instead of clipping them. Short entries are kept
         together (see below). --}}
    @foreach($related_work as $key)
        @php
            $listLines = function ($items) {
                return array_map(function ($row) {
                    return [$row['marker'] === '•' ? 'l3' : 'o' . $row['level'], e($row['text']), $row['marker']];
                }, \App\Services\OutlineList::rows(collect($items)->pluck('description')->all()));
            };
            $lines = [
                ['l1', 'Duration: <span style="margin-left: 5px">' . e($key['duration']) . '</span>'],
                ['l1', 'Position: <span style="margin-left: 5px">' . e($key['position']) . '</span>'],
                ['l1', 'Name of Office/Unit: <span style="margin-left: 5px">' . e($key['office_unit']) . '</span>'],
                ['l1', 'Immediate Supervisor: <span style="margin-left: 5px">' . e($key['supervisor']) . '</span>'],
                ['l1', 'Name of Agency/Organization and Location: <span style="margin-left: 5px">' . e($key['agency']) . '</span>'],
                ['gap', ''],
                ['l2', 'List of Accomplishments and Contributions (if any)'],
            ];
            $lines = array_merge($lines, $listLines($key['accomplishments']));
            $lines[] = ['gap', ''];
            $lines[] = ['l2', 'Summary of Actual Duties'];
            $lines = array_merge($lines, $listLines($key['duties']));
            $last = count($lines) - 1;
        @endphp
        {{-- Keep short entries on one page; let long ones flow so they don't leave a blank gap. --}}
        <table class="we-entry"{!! count($lines) <= 40 ? ' style="page-break-inside: avoid"' : '' !!}>
            @foreach($lines as $i => $line)
                @php [$level, $html] = $line; @endphp
                <tr class="bl br{{ $i === 0 ? ' bt' : '' }}{{ $i === $last ? ' bb' : '' }}">
                    <td class="we-{{ $level }}{{ $i === 0 ? ' we-first' : '' }}{{ $i === $last ? ' we-last' : '' }}">
                        @if($level === 'gap')
                            &nbsp;
                        @elseif($level === 'o1' || $level === 'o2')
                            <span class="we-marker">{{ $line[2] }}</span>{!! $html !!}
                        @else
                            <span class="we-bullet">&bull;</span>{!! $html !!}
                        @endif
                    </td>
                </tr>
            @endforeach
        </table>
    @endforeach
    <table style="margin-top: 25px">
        <tr>
            <td style="width: 65%"></td>
            <td class="bb"></td>
            <td style="width: 5%"></td>
        </tr>
        <tr>
            <td></td>
            <td class="center">
                (Signature over Printed Name<br/> of Employee Applicant)
            </td>
            <td></td>
        </tr>
        <tr>
            <td></td>
            <td>
                <div style="padding-top: 20px">
                    Date:&nbsp;&nbsp;&nbsp;________________
                </div>
            </td>
            <td></td>
        </tr>
    </table>
</div>
</body>
</html>
