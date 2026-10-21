<x-mail::message>
# {{ __('agenda.correo.saludo') }}

**{{ $titulo }}**<br>
{{ $cuando }}

- **{{ __('agenda.correo.tipo') }}:** {{ $tipo }}
- **{{ __('agenda.correo.lugar') }}:** {{ $lugar }}
- **{{ __('agenda.correo.responsable') }}:** {{ $responsable ?? __('agenda.correo.sin_responsable') }}
@if ($solicitante)
- **{{ __('agenda.correo.solicitante') }}:** {{ $solicitante }}
@endif

{{ __('agenda.correo.avise') }}

@if ($whatsapp)
<x-mail::button :url="$whatsapp" color="success">
{{ __('agenda.correo.boton') }}
</x-mail::button>
@endif

<small>{{ __('agenda.correo.pie') }}</small>
</x-mail::message>
