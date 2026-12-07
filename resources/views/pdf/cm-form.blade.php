<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <style>
    @include('pdf.partials.style')
  </style>
</head>
<body>
  <table class="head">
    <tr>
      <td class="logo"><img src="{{ $logo }}"></td>
      <td>
        <div class="l1">Republic of the Philippines</div>
        <div class="l2">DEPARTMENT OF HEALTH</div>
        <div class="l3">Center for Health Development XII</div>
      </td>
    </tr>
  </table>

  <div class="title">ICT TROUBLESHOOTING REQUEST FORM</div>

  <table class="row"><tr><td class="lbl">Job Order no. :</td><td class="u">{{ $formNo }}</td></tr></table>
  <table class="row"><tr><td class="lbl">Requesting Personnel:</td><td class="u">{{ $requesting }}</td></tr></table>
  <table class="row"><tr><td class="lbl">Unit/Section:</td><td class="u">{{ $division }}</td></tr></table>
  <table class="row"><tr><td class="lbl">Equipment:</td><td class="u">{{ $equipment }}</td></tr></table>
  <table class="row"><tr><td class="lbl">Brand/Model: (Optional)</td><td class="u">{{ $brandModel }}</td></tr></table>
  <div class="block-label">Nature of Complaint:</div>
  <div class="lines">{!! $complaint !!}</div>

  <div class="space"></div>
  <table class="row"><tr><td class="lbl">Requested By:</td><td class="u">{{ $requesting }}</td></tr></table>
  <table class="row"><tr><td class="lbl">Date and Time:</td><td class="u">{{ $requestedAt }}</td></tr></table>

  <div class="space"></div>
  <div class="block-label">Action Taken:</div>
  <div class="lines">{!! $actionTaken !!}</div>
  <table class="row"><tr><td class="lbl">Date and Time Accomplished:</td><td class="u">{{ $accomplished }}</td></tr></table>

  <div class="space"></div>
  <div class="block-label">Findings/Recommendation:</div>
  <div class="lines">{!! $findings !!}</div>

  <table class="sign">
    <tr><td class="name">{{ $itPersonnel }}</td></tr>
    <tr><td class="cap">IT Personnel</td></tr>
  </table>

  <table class="foot">
    <tr>
      <td><table class="row"><tr><td class="lbl">Noted by:</td><td class="u">{{ $notedBy }}</td></tr></table></td>
      <td class="code">CHD12-ICT-SOP02-Form1 Rev0</td>
    </tr>
  </table>
  <div class="note">{{ $convertedFrom }}</div>
  @if ($convertedTo)<div class="note">{{ $convertedTo }}</div>@endif

</body>
</html>
