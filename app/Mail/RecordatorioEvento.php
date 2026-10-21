<?php

declare(strict_types=1);

namespace App\Mail;

use App\Enums\PrioridadEvento;
use App\Models\AgendaEvento;
use App\Queries\SemanaAgenda;
use App\Support\FechaLocal;
use App\Support\WhatsApp;
use Carbon\CarbonInterval;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/**
 * Recordatorio de un evento de la agenda (RF-AGE-07): qué, cuándo, dónde, el responsable y el
 * botón "Avisar por WhatsApp" para avisarle (RF-AGE-06), con la línea gráfica de Electum
 * (components/correo/layout) y su versión en texto. Lo que escriben las personas lo escapa Blade:
 * no se vuelve enlace, formato ni HTML.
 */
final class RecordatorioEvento extends Mailable
{
    /** Fondo y texto del chip de cada tipo, como en la agenda (RF-AGE-02). */
    private const array COLOR_TIPO = [
        'reunion' => ['#e7eeff', '#1840b8'],
        'recorrido' => ['#e2f5ec', '#0f7a55'],
        'evento_publico' => ['#fff1db', '#9a5300'],
        'medios' => ['#f1eafe', '#7c3aed'],
        'institucional' => ['#0a0f2c', '#ffffff'],
    ];

    public function __construct(public readonly AgendaEvento $evento) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->asunto());
    }

    public function content(): Content
    {
        $evento = $this->evento;
        $zona = FechaLocal::zona();
        $inicio = $evento->inicio->setTimezone($zona);
        $horas = $inicio->format('g:i a').($evento->fin === null ? '' : ' – '.$evento->fin->setTimezone($zona)->format('g:i a'));
        $responsable = $evento->responsable;
        $solicitante = implode(' · ', array_filter([
            $evento->solicitante_nombre, $evento->solicitante_organizacion,
            $evento->solicitante_telefono === null ? null : "Tel. {$evento->solicitante_telefono}",
        ]));

        return new Content(view: 'mail.recordatorio-evento', text: 'mail.recordatorio-evento-texto', with: [
            'asunto' => $this->asunto(),
            'titulo' => $evento->titulo,
            'tipo' => $evento->tipo->etiqueta(),
            'colorTipo' => self::COLOR_TIPO[$evento->tipo->value],
            'prioridadAlta' => $evento->prioridad === PrioridadEvento::Alta,
            'fecha' => Str::ucfirst($inicio->translatedFormat('l j \d\e F')),
            'horas' => $horas,
            'cuando' => __('agenda.correo.cuando', ['fecha' => $inicio->translatedFormat('l j \d\e F'), 'hora' => $horas]),
            'faltan' => __('agenda.correo.empieza', [
                'tiempo' => CarbonInterval::minutes($evento->recordatorio_minutos)->cascade()->locale((string) app()->getLocale())->forHumans(),
            ]),
            'lugar' => $evento->lugar,
            'datos' => self::datos([
                'agenda.correo.lugar' => $evento->lugar,
                'agenda.correo.objetivo' => $evento->objetivo,
                'agenda.correo.responsable' => $responsable === null
                    ? (string) __('agenda.correo.sin_responsable')
                    : trim("{$responsable->codigo} · {$responsable->nombre}".($responsable->telefono === null ? '' : " · Tel. {$responsable->telefono}")),
                'agenda.correo.solicitante' => $solicitante,
            ]),
            'whatsapp' => $responsable === null ? null : WhatsApp::enlace($responsable->telefono, SemanaAgenda::mensaje($evento)),
        ]);
    }

    /**
     * Las filas de datos con su etiqueta traducida, sin las vacías.
     *
     * @param  array<string, string|null>  $filas  clave de traducción => valor
     * @return array<string, string>
     */
    private static function datos(array $filas): array
    {
        $datos = [];

        foreach ($filas as $clave => $valor) {
            if ($valor !== null && $valor !== '') {
                $datos[(string) __($clave)] = $valor;
            }
        }

        return $datos;
    }

    private function asunto(): string
    {
        return (string) __('agenda.correo.asunto', [
            'titulo' => $this->evento->titulo,
            'hora' => $this->evento->inicio->setTimezone(FechaLocal::zona())->format('g:i a'),
        ]);
    }
}
