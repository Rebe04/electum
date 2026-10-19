<?php

declare(strict_types=1);

namespace App\Support;

use Spatie\Csp\Directive;
use Spatie\Csp\Keyword;
use Spatie\Csp\Policy;
use Spatie\Csp\Preset;

/**
 * CSP estricta (doc 06 §7) (blob:, worker, manifest) y nonce para Vite.
 */
final class PoliticaCsp implements Preset
{
    public function configure(Policy $policy): void
    {
        $policy
            ->add(Directive::DEFAULT, Keyword::SELF)
            ->add(Directive::SCRIPT, Keyword::SELF)
            ->add(Directive::STYLE, Keyword::SELF)
            ->add(Directive::IMG, [Keyword::SELF, 'data:', 'blob:'])
            ->add(Directive::CONNECT, Keyword::SELF)
            ->add(Directive::FONT, Keyword::SELF)
            ->add(Directive::WORKER, Keyword::SELF)
            ->add(Directive::MANIFEST, Keyword::SELF)
            ->add(Directive::OBJECT, Keyword::NONE)
            ->add(Directive::BASE, Keyword::NONE)
            ->add(Directive::FORM_ACTION, Keyword::SELF)
            ->add(Directive::FRAME_ANCESTORS, Keyword::NONE);

        // RNF-11: el navegador solo puede enviar errores al servidor de Sentry de su DSN.
        $sentry = self::origenSentry(config('campana.sentry_navegador'));

        if ($sentry !== null) {
            $policy->add(Directive::CONNECT, $sentry);
        }

        // Con CSP_NONCE_ENABLED=false spatie no registra el nonce; no se debe fallar por eso.
        if (app()->bound('csp-nonce')) {
            $policy->addNonce(Directive::SCRIPT)->addNonce(Directive::STYLE);
        }
    }

    /** "https://clave@o1.ingest.us.sentry.io/2" → "https://o1.ingest.us.sentry.io"; null si no es un DSN https. */
    public static function origenSentry(mixed $dsn): ?string
    {
        $partes = is_string($dsn) ? parse_url(trim($dsn)) : false;

        if (! is_array($partes) || ($partes['scheme'] ?? null) !== 'https' || ! isset($partes['host'])) {
            return null;
        }

        return 'https://'.$partes['host'].(isset($partes['port']) ? ':'.$partes['port'] : '');
    }
}
