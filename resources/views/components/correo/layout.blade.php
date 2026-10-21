@props(['titulo', 'preheader' => '', 'pie' => null])
{{--
    Diseño de los correos con la línea gráfica de ELECTUM DATA (RF-AGE-07): encabezado azul noche
    con el logo y el nombre de la campaña, tarjeta blanca y pie de la marca. Tablas y estilos en
    línea porque Gmail y Outlook ignoran la mayoría del CSS; el logo es un PNG (no SVG).
--}}
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>{{ $titulo }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f6fb;-webkit-text-size-adjust:100%;">
<div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;color:#f4f6fb;font-size:1px;line-height:1px;">{{ $preheader }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f4f6fb;">
<tr>
<td align="center" style="padding:24px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;">
<tr>
<td style="background-color:#0a0f2c;border-radius:16px 16px 0 0;padding:20px 24px;">
<table role="presentation" cellpadding="0" cellspacing="0" border="0">
<tr>
<td style="vertical-align:middle;padding-right:12px;">
<img src="{{ asset('correo/electum.png') }}" width="42" height="40" alt="ELECTUM DATA" style="display:block;border:0;width:42px;height:40px;">
</td>
<td style="vertical-align:middle;font-family:'Lexend','Segoe UI',Arial,sans-serif;">
<div style="color:#ffffff;font-size:15px;font-weight:700;letter-spacing:3px;line-height:20px;">ELECTUM DATA</div>
<div style="color:#aeb8d8;font-size:13px;line-height:18px;">{{ config('app.name') }}</div>
</td>
</tr>
</table>
</td>
</tr>
<tr>
<td style="background-color:#1e5bff;background-image:linear-gradient(90deg,#27c4ff,#1e5bff 55%,#3b3fe0);height:4px;line-height:4px;font-size:4px;">&nbsp;</td>
</tr>
<tr>
<td style="background-color:#ffffff;border:1px solid #dce2ee;border-top:0;border-radius:0 0 16px 16px;padding:28px 24px;font-family:'Segoe UI',Arial,sans-serif;font-size:16px;line-height:24px;color:#0e1530;">
{{ $slot }}
</td>
</tr>
<tr>
<td align="center" style="padding:20px 12px 8px;font-family:'Segoe UI',Arial,sans-serif;font-size:12px;line-height:18px;color:#55607a;">
@if ($pie)
<p style="margin:0 0 8px;">{{ $pie }}</p>
@endif
<p style="margin:0;"><strong style="color:#0e1530;letter-spacing:1px;">ELECTUM DATA</strong> · {{ __('correo.marca') }}</p>
</td>
</tr>
</table>
</td>
</tr>
</table>
</body>
</html>
