<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <style>
    /* Follows the TA paper form (DOH-CHD12-MSDICT-SOP-03Form1), on one 8.5 x 6.5 in page */
    @page { margin: 14pt 70pt 12pt 58pt; }
    body { font-family: Helvetica, Arial, sans-serif; font-size: 9.5pt; line-height: 11pt; color: #000; }
    table { border-collapse: collapse; }

    .head { width: 88%; margin-left: 6%; border: 1pt solid #000; }
    .head td { padding: 3pt 4pt; vertical-align: middle; text-align: center; }
    .head .logo { width: 16%; }
    .head .logo img { width: 48pt; }
    .head .l1 { font-size: 11pt; line-height: 13pt; }
    .head .l2 { font-size: 11pt; line-height: 13pt; font-weight: bold; }
    .head .l3 { font-size: 10.5pt; line-height: 13pt; }

    .title { text-align: center; font-size: 10.5pt; font-weight: bold; margin: 8pt 0 3pt 0; }

    /* "Label: ______" pieces; several can sit on one row */
    .row td { padding: 0; height: 16pt; vertical-align: bottom; white-space: nowrap; }
    .row .lbl { font-weight: bold; padding-right: 3pt; }
    .row .u { border-bottom: 0.75pt solid #000; font-size: 8.5pt; padding-left: 2pt; }
    .row .sp { width: 18pt; }

    .block-label { font-weight: bold; height: 16pt; line-height: 16pt; }
    .line { border-bottom: 0.75pt solid #000; height: 12pt; line-height: 12pt; font-size: 8pt; padding-left: 2pt; overflow: hidden; white-space: nowrap; }

    .dashes { width: 95%; margin-top: 4pt; }
    .dashes td { text-align: center; font-weight: bold; height: 12pt; padding: 0; }
    .dashes td.first { text-align: left; }

    .code { text-align: right; margin-top: 6pt; font-size: 9pt; }
    .note { font-size: 7pt; line-height: 8pt; color: #444; text-align: right; }
  </style>
</head>
<body>
  <table class="head">
    <tr>
      <td class="logo"><img src="{{ $logo }}"></td>
      <td>
        <div class="l1">Republic of the Philippines</div>
        <div class="l2">DEPARTMENT OF HEALTH</div>
        <div class="l3">Center for Health Development - SOCCSKSARGEN</div>
      </td>
      <td class="logo">@if ($regionLogo)<img src="{{ $regionLogo }}">@endif</td>
    </tr>
  </table>

  <div class="title">ICT TECHNICAL ASSISTANCE REQUEST FORM</div>

  <table class="row">
    <tr>
      <td class="lbl">Date:</td><td class="u" style="width: 132pt;">{{ $requestDate }}</td><td class="sp"></td>
      <td class="lbl">Time:</td><td class="u" style="width: 58pt;">{{ $requestTime }}</td><td class="sp"></td>
      <td class="lbl">T.A Form No.</td><td class="u" style="width: 80pt;">{{ $formNo }}</td>
    </tr>
  </table>
  <table class="row"><tr><td class="lbl">Equipment:</td><td class="u" style="width: 108pt;">{{ $equipment }}</td></tr></table>
  <table class="row"><tr><td class="lbl">Division/Section :</td><td class="u" style="width: 98pt;">{{ $division }}</td></tr></table>
  <table class="row"><tr><td class="lbl">Requesting Personnel:</td><td class="u" style="width: 168pt;">{{ $requesting }}</td></tr></table>
  <table class="row"><tr><td class="lbl">IT Personnel :</td><td class="u" style="width: 211pt;">{{ $itPersonnel }}</td></tr></table>

  <div class="block-label">Nature of Complaint/Request</div>
  {!! $complaint !!}

  <table class="dashes">
    <tr>
      <td class="first">-</td>
      @for ($i = 0; $i < 13; $i++)<td>-</td>@endfor
    </tr>
  </table>

  <div class="block-label">Action Taken/Remarks:</div>
  {!! $actionTaken !!}

  <div class="block-label" style="margin-top: 3pt;">Action Taken</div>
  <table class="row" style="margin-top: -3pt;">
    <tr>
      <td class="lbl">Date:</td><td class="u" style="width: 76pt;">{{ $actionDate }}</td><td style="width: 3pt;"></td>
      <td class="lbl">Time:</td><td class="u" style="width: 60pt;">{{ $actionTime }}</td>
    </tr>
  </table>
  <div class="block-label">Task Completed</div>
  <table class="row" style="margin-top: -3pt;">
    <tr>
      <td class="lbl">Date:</td><td class="u" style="width: 76pt;">{{ $completedDate }}</td><td style="width: 3pt;"></td>
      <td class="lbl">Time:</td><td class="u" style="width: 60pt;">{{ $completedTime }}</td>
    </tr>
  </table>

  {{-- Room above the line for the end user's signature --}}
  <table class="row" style="margin-top: 28pt;">
    <tr>
      <td class="lbl">Confirmed by End user:</td><td class="u" style="width: 124pt;">{{ $confirmedBy }}</td><td class="sp" style="width: 11pt;"></td>
      <td class="lbl">Noted by:</td><td class="u" style="width: 130pt;">{{ $notedBy }}</td>
    </tr>
  </table>

  <div class="code">DOH-CHD12-MSDICT-SOP-03Form1 Rev0</div>
  <div class="note">{{ $convertedFrom }}</div>
  @if ($convertedTo)<div class="note">{{ $convertedTo }}</div>@endif

</body>
</html>
