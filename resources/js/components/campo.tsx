import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

type Control = {
    id: string;
    'aria-invalid'?: true;
    'aria-describedby'?: string;
};

type Props = {
    id: string;
    etiqueta: string;
    nota?: string;
    error?: string;
    opcional?: boolean;
    className?: string;
    children: (control: Control) => ReactNode;
};

/** Etiqueta asociada, control, nota y error en línea (doc 06 §4, RNF-06). */
export default function Campo({
    id,
    etiqueta,
    nota,
    error,
    opcional,
    className,
    children,
}: Props) {
    const describe = [nota && `${id}-nota`, error && `${id}-error`]
        .filter(Boolean)
        .join(' ');

    return (
        <div className={cn('grid min-w-0 gap-1.5', className)}>
            <Label htmlFor={id}>
                {etiqueta}
                {opcional && (
                    <span className="font-normal text-suave"> (opcional)</span>
                )}
            </Label>
            {children({
                id,
                'aria-invalid': error ? true : undefined,
                'aria-describedby': describe || undefined,
            })}
            {nota && (
                <p id={`${id}-nota`} className="text-sm text-suave">
                    {nota}
                </p>
            )}
            <InputError id={`${id}-error`} role="alert" message={error} />
        </div>
    );
}
