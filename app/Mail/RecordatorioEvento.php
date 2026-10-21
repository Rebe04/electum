<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\AgendaEvento;
use App\Queries\SemanaAgenda;
use App\Support\FechaLocal;
use App\Support\WhatsApp;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Recordatorio de un evento de la agenda (RF-AGE-07): qué, cuándo, dónde, el responsable y el
 * botón "Avisar por WhatsApp" para avisarle (RF-AGE-06).
 */
final class RecordatorioEvento extends Mailable
{
    public function __construct(public readonly AgendaEvento $evento) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('agenda.correo.asunto', [
            'titulo' => $this->evento->titulo,
            'hora' => $this->evento->inicio->setTimezone(FechaLocal::zona())->format('g:i a'),
        ]));
    }

    public function content(): Content
    {
        $evento = $this->evento;
        $inicio = $evento->inicio->setTimezone(FechaLocal::zona());
        $responsable = $evento->responsable;

        return new Content(markdown: 'mail.recordatorio-evento', with: [
            'titulo' => $evento->titulo,
            'cuando' => __('agenda.correo.cuando', [
                'fecha' => $inicio->translatedFormat('l j \d\e F'),
                'hora' => $inicio->format('g:i a').($evento->fin === null ? '' : ' – '.$evento->fin->setTimezone(FechaLocal::zona())->format('g:i a')),
            ]),
            'tipo' => $evento->tipo->etiqueta(),
            'lugar' => $evento->lugar,
            'responsable' => $responsable === null ? null : trim("{$responsable->codigo} · {$responsable->nombre}".($responsable->telefono === null ? '' : " · Tel. {$responsable->telefono}")),
            'solicitante' => implode(' · ', array_filter([$evento->solicitante_nombre, $evento->solicitante_organizacion, $evento->solicitante_telefono === null ? null : "Tel. {$evento->solicitante_telefono}"])) ?: null,
            'whatsapp' => $responsable === null ? null : WhatsApp::enlace($responsable->telefono, SemanaAgenda::mensaje($evento)),
        ]);
    }
}
