<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $draft->draft_no }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #0f1f3d; font-size: 12px; margin: 0; }
        .head { background: #2f6fed; color: #fff; padding: 18px 24px; }
        .head h1 { margin: 0; font-size: 18px; }
        .body { padding: 24px; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 8px 10px; border-bottom: 1px solid #dbe7f7; vertical-align: top; }
        .meta { color: #5b6b86; margin-bottom: 14px; }
    </style>
</head>
<body>
    <div class="head"><h1>{{ setting('company_name', 'Your Flight Hub Ltd') }} · {{ $draft->type->name }} {{ $draft->draft_no }}</h1></div>
    <div class="body">
        <p class="meta">Booking {{ $draft->booking->invoice_no }} · {{ $draft->booking->customer_name }} · {{ $draft->booking->route() }} · Status {{ $draft->status->label() }}</p>
        @include('sales.drafts.values', ['draft' => $draft])
        @if ($draft->notes)
            <p style="white-space: pre-line; margin-top: 16px">{{ $draft->notes }}</p>
        @endif
        <p class="meta" style="margin-top: 24px">Prepared by {{ $draft->creator?->name }} · {{ fmt_datetime($draft->updated_at) }}</p>
    </div>
</body>
</html>
