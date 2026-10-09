import { DURACION_AVISO } from '@/lib/avisos';
import { Toaster as Sonner, type ToasterProps } from 'sonner';

/**
 * Avisos (doc 06 §2): arriba al centro, máximo 2 visibles, ancho min(92vw, 420px) y por
 * debajo del área segura superior. El CSS de sonner va en app.css (CSP sin unsafe-inline);
 * `style` aquí es de React (CSSOM), permitido por la CSP.
 */
function Toaster({ ...props }: ToasterProps) {
    return (
        <Sonner
            theme="light"
            className="toaster group"
            position="top-center"
            visibleToasts={2}
            duration={DURACION_AVISO}
            containerAriaLabel="Avisos"
            offset={{ top: 'calc(env(safe-area-inset-top) + 24px)' }}
            mobileOffset={{ top: 'calc(env(safe-area-inset-top) + 16px)' }}
            style={
                {
                    '--width': 'min(92vw, 420px)',
                    '--normal-bg': 'var(--popover)',
                    '--normal-text': 'var(--popover-foreground)',
                    '--normal-border': 'var(--border)',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

export { Toaster };
