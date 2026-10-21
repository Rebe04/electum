{{-- RF-AGE-07: recordatorio de un evento de la agenda, con la línea gráfica de Electum. --}}
<x-correo.layout :titulo="$asunto" :preheader="$cuando.' · '.$lugar" :pie="__('agenda.correo.pie')">
<p style="margin:0 0 6px;font-size:12px;line-height:16px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:#1e5bff;">{{ __('agenda.correo.saludo') }}</p>
<h1 style="margin:0 0 12px;font-family:'Lexend','Segoe UI',Arial,sans-serif;font-size:22px;line-height:28px;font-weight:700;color:#0e1530;">{{ $titulo }}</h1>
<p style="margin:0 0 20px;">
<span style="display:inline-block;padding:3px 10px;border-radius:999px;background-color:{{ $colorTipo[0] }};color:{{ $colorTipo[1] }};font-size:12px;line-height:18px;font-weight:700;text-transform:uppercase;">{{ $tipo }}</span>
@if ($prioridadAlta)
<span style="display:inline-block;padding:3px 10px;border-radius:999px;background-color:#fde7ea;color:#c0263a;font-size:12px;line-height:18px;font-weight:700;text-transform:uppercase;">{{ __('agenda.correo.prioridad_alta') }}</span>
@endif
</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;">
<tr>
<td style="background-color:#e7eeff;border-left:4px solid #1e5bff;border-radius:8px;padding:14px 16px;">
<div style="font-family:'Lexend','Segoe UI',Arial,sans-serif;font-size:18px;line-height:24px;font-weight:700;color:#0e1530;">{{ $fecha }}</div>
<div style="font-size:16px;line-height:24px;color:#0e1530;">{{ $horas }}</div>
<div style="font-size:13px;line-height:20px;color:#1840b8;font-weight:600;">{{ $faltan }}</div>
</td>
</tr>
</table>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;font-size:15px;line-height:22px;">
@foreach ($datos as $etiqueta => $valor)
<tr>
<td style="padding:8px 12px 8px 0;border-bottom:1px solid #eef2f9;color:#55607a;white-space:nowrap;vertical-align:top;width:110px;">{{ $etiqueta }}</td>
<td style="padding:8px 0;border-bottom:1px solid #eef2f9;color:#0e1530;vertical-align:top;">{{ $valor }}</td>
</tr>
@endforeach
</table>
<p style="margin:0 0 16px;">{{ __('agenda.correo.avise') }}</p>
@if ($whatsapp)
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 4px;">
<tr>
<td style="background-color:#128c7e;border-radius:10px;">
<a href="{{ $whatsapp }}" target="_blank" rel="noopener" style="display:inline-block;padding:12px 22px;font-family:'Segoe UI',Arial,sans-serif;font-size:16px;line-height:20px;font-weight:700;color:#ffffff;text-decoration:none;border-radius:10px;">{{ __('agenda.correo.boton') }}</a>
</td>
</tr>
</table>
@endif
</x-correo.layout>
