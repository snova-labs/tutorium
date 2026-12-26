{{--
  An invoice, for an accounts department.

  Every figure here comes from Invoice::figures() — the same set the API returns. Nothing on this
  page computes anything: if a number looks wrong, it is wrong in the invoice row, which is the
  only place it can be wrong.

  Styling is deliberately plain: this renders through the pure-PHP PDF engine by default, which
  lays out tables reliably and very little else.
--}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $figures['number'] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1a2332; line-height: 1.5; }
        .head { border-bottom: 2px solid #1B5FAA; padding-bottom: 10px; margin-bottom: 16px; }
        .brand { font-size: 15px; font-weight: bold; }
        .num { font-size: 15px; font-weight: bold; text-align: right; }
        .sub { font-size: 10px; color: #6b7280; margin-top: 2px; }
        h2 { font-size: 9px; text-transform: uppercase; letter-spacing: 1px; color: #1B5FAA;
             margin: 16px 0 6px; }
        table { width: 100%; border-collapse: collapse; }
        .lines th { text-align: left; font-size: 9px; text-transform: uppercase; color: #6b7280;
                    border-bottom: 1px solid #e5e7eb; padding: 6px 4px; }
        .lines td { border-bottom: 1px solid #f1f1ef; padding: 6px 4px; vertical-align: top; }
        .right { text-align: right; }
        .lines .count { text-align: right; padding-right: 12px; }
        .totals td { padding: 4px 4px; }
        .totals .label { color: #6b7280; }
        .totals .grand td { border-top: 2px solid #1a2332; font-weight: bold; font-size: 13px;
                            padding-top: 7px; }
        .draft { border: 1px solid #92400e; background: #fffbeb; color: #92400e;
                 padding: 8px 11px; margin-bottom: 14px; font-weight: bold; }
        .notes { border-left: 2px solid #1B5FAA; background: #faf7f2; padding: 8px 11px; }
        .notes li { margin-bottom: 3px; }
        ul { margin: 4px 0; padding-left: 16px; }
        .foot { margin-top: 20px; padding-top: 8px; border-top: 1px solid #e5e7eb;
                font-size: 8px; color: #9ca3af; text-align: center; }
        .muted { color: #6b7280; }
    </style>
</head>
<body>

<div class="head">
    {{-- A table, not flexbox: the pure-PHP engine lays tables out reliably and little else. --}}
    <table>
        <tr>
            <td>
                <div class="brand">{{ $academy }}</div>
                <div class="sub">Invoice</div>
            </td>
            <td class="num">
                {{ $figures['number'] }}
                <div class="sub">
                    {{ $figures['period']['start'] }} to {{ $figures['period']['end'] }}
                </div>
            </td>
        </tr>
    </table>
</div>

@if ($figures['status'] === 'draft')
    {{-- Said on the document itself, not only on the screen it was downloaded from: a draft that
         reaches an accounts department without this line gets paid, and our own figures are not
         final until the period closes. --}}
    <div class="draft">Draft — not a request for payment. Figures may still change.</div>
@endif

@if ($figures['status'] === 'void')
    <div class="draft">Void — this invoice has been cancelled and is not payable.</div>
@endif

<table>
    <tr>
        <td style="width: 55%; vertical-align: top;">
            <h2>Billed to</h2>
            <div>{{ $billTo }}</div>
            @foreach ($address as $line)
                <div class="muted">{{ $line }}</div>
            @endforeach
            @if ($taxId)
                <div class="muted">Tax ID {{ $taxId }}</div>
            @endif
            @if ($billEmail)
                <div class="muted">{{ $billEmail }}</div>
            @endif
        </td>
        <td style="vertical-align: top;">
            <h2>Status</h2>
            <div>{{ ucfirst($figures['status']) }}</div>
            @if ($figures['issued_on'])
                <div class="muted">Issued on {{ $figures['issued_on'] }}</div>
            @endif
            @if ($figures['paid_on'])
                <div class="muted">Paid on {{ $figures['paid_on'] }}</div>
            @endif
        </td>
    </tr>
</table>

<h2>What is being charged</h2>

<table class="lines">
    <thead>
    <tr>
        <th>Description</th>
        <th>Period</th>
        <th class="count">Counted</th>
        <th>Counted on</th>
        <th class="right">Each</th>
        <th class="right">Amount</th>
    </tr>
    </thead>
    <tbody>
    @forelse ($figures['lines'] as $line)
        <tr>
            <td>{{ $line['description'] }}</td>
            <td class="muted">{{ $line['period']['start'] }} – {{ $line['period']['end'] }}</td>
            <td class="count">{{ $line['quantity'] }}</td>
            {{-- The day the count came from, so the customer can check it against their own
                 roster for that day rather than taking the figure on trust (FR-BIL-4). --}}
            <td class="muted">{{ $line['basis_date'] ?? '—' }}</td>
            <td class="right">{{ $line['unit_price'] }}</td>
            <td class="right">{{ $line['amount'] }}</td>
        </tr>
    @empty
        {{-- An invoice with no lines is one composed before lines existed; the headline figures
             below are still the ones that were billed. --}}
        <tr>
            <td>Active learners</td>
            <td class="muted">{{ $figures['period']['start'] }} – {{ $figures['period']['end'] }}</td>
            <td class="count">{{ $figures['quantity'] }}</td>
            <td class="muted">{{ $figures['basis_date'] ?? '—' }}</td>
            <td class="right">{{ $figures['unit_price'] }}</td>
            <td class="right">{{ $figures['subtotal'] }}</td>
        </tr>
    @endforelse
    </tbody>
</table>

<table class="totals" style="width: 55%; margin-left: 45%; margin-top: 10px;">
    <tr>
        <td class="label">Subtotal</td>
        <td class="right">{{ $figures['subtotal'] }}</td>
    </tr>
    {{-- Always shown, including as 0.00: an accounts department reconciling a total wants to see
         that the minimum was considered, not to wonder whether the row is missing. --}}
    <tr>
        <td class="label">Minimum charge adjustment</td>
        <td class="right">{{ $figures['minimum_adjustment'] }}</td>
    </tr>
    <tr>
        <td class="label">Tax</td>
        <td class="right">{{ $figures['tax'] }}</td>
    </tr>
    <tr class="grand">
        <td>Total</td>
        <td class="right">{{ $figures['total'] }}</td>
    </tr>
</table>

@if ($figures['tax_note'])
    <p class="muted" style="margin-top: 10px;">{{ $figures['tax_note'] }}</p>
@endif

@if (! empty($figures['notes']))
    <h2>How this figure was reached</h2>
    <div class="notes">
        <ul>
            @foreach ($figures['notes'] as $note)
                <li>{{ $note }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="foot">
    {{ $figures['number'] }} · {{ $academy }} · every figure on this invoice can be traced to the
    day it was counted
</div>

</body>
</html>
