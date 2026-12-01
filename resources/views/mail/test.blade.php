@extends('mail.layout')

@section('body')
    <tr>
        <td style="padding:24px;">
            <div style="font-size:20px; font-weight:bold;">Your mail settings work</div>
            <p style="margin:10px 0 0; font-size:14px; line-height:20px; color:#334155;">
                Alert emails of {{ $company['name'] }} will arrive like this one.
            </p>
        </td>
    </tr>
@endsection
