{{-- Versión en texto (text/plain): sin escapar como HTML. --}}
{!! __('agenda.correo.saludo') !!} · ELECTUM DATA · {!! config('app.name') !!}

{!! $titulo !!}
{!! $cuando !!} ({!! $faltan !!})

@foreach ($datos as $etiqueta => $valor)
{!! $etiqueta !!}: {!! $valor !!}
@endforeach

{!! __('agenda.correo.avise') !!}
@if ($whatsapp)
{!! __('agenda.correo.boton') !!}: {!! $whatsapp !!}
@endif

{!! __('agenda.correo.pie') !!}
