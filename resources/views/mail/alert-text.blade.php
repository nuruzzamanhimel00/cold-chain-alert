{!! $company['name'] !!}

{!! $status !!}: {!! $headline !!}
@if ($reading !== null)
Reading: {!! $reading !!}
@endif
{!! $advice !!}

@foreach ($details as $label => $detail)
{!! $label !!}: {!! $detail !!}
@endforeach

Times are shown in {!! $company['timezone'] !!}.
Alert history: {!! $link !!}
@if ($company['contact_email'])
Questions? Write to {!! $company['contact_email'] !!}
@endif
