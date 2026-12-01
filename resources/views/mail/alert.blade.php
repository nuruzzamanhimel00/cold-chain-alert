@extends('mail.layout')

@section('body')
    <tr>
        <td style="padding:20px 24px; background:{{ $alerting ? '#fef2f2' : '#f0fdf4' }}; border-bottom:3px solid {{ $alerting ? '#dc2626' : '#16a34a' }};">
            <span style="display:inline-block; padding:4px 10px; border-radius:999px; background:{{ $alerting ? '#dc2626' : '#16a34a' }}; color:#ffffff; font-size:12px; font-weight:bold; letter-spacing:1px;">{{ $status }}</span>
            <div style="margin-top:12px; font-size:20px; line-height:26px; font-weight:bold;">{{ $headline }}</div>
            @if ($reading !== null)
                <div style="margin-top:10px; font-size:36px; line-height:42px; font-weight:bold; color:{{ $alerting ? '#dc2626' : '#16a34a' }};">{{ $reading }}</div>
            @endif
            <div style="margin-top:8px; font-size:14px; line-height:20px; color:#334155;">{{ $advice }}</div>
        </td>
    </tr>
    <tr>
        <td style="padding:16px 24px 4px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px; line-height:20px;">
                @foreach ($details as $label => $detail)
                    <tr>
                        <td style="padding:8px 12px 8px 0; border-bottom:1px solid #f1f5f9; color:#64748b; width:40%; vertical-align:top;">{{ $label }}</td>
                        <td style="padding:8px 0; border-bottom:1px solid #f1f5f9; font-weight:bold; vertical-align:top;">{{ $detail }}</td>
                    </tr>
                @endforeach
            </table>
            <p style="margin:10px 0 0; font-size:12px; color:#64748b;">Times are shown in {{ $company['timezone'] }}.</p>
        </td>
    </tr>
    <tr>
        <td style="padding:16px 24px 24px;">
            <a href="{{ $link }}" style="display:inline-block; padding:12px 22px; border-radius:8px; background:#2563eb; color:#ffffff; font-size:14px; font-weight:bold; text-decoration:none;">View alert history</a>
        </td>
    </tr>
@endsection
