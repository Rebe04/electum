import type { ReactNode } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Drawer,
    DrawerContent,
    DrawerDescription,
    DrawerFooter,
    DrawerHeader,
    DrawerTitle,
} from '@/components/ui/drawer';
import { useEsEscritorio } from '@/hooks/use-es-escritorio';
import { useTeclado } from '@/hooks/use-teclado';
import { cn } from '@/lib/utils';

type Props = {
    abierto: boolean;
    onCerrar: () => void;
    titulo: string;
    descripcion?: string;
    children?: ReactNode;
    acciones?: ReactNode;
    rol?: 'dialog' | 'alertdialog';
    /** Formularios largos: en escritorio la ventana es más ancha (768 px en vez de 560). */
    amplio?: boolean;
};

/**
 * Modal responsivo (doc 06 §2 y §4): bottom sheet en móvil, Dialog centrado desde 640 px.
 * Nunca pasa del alto de la pantalla: el contenido se desplaza y título y botones quedan fijos.
 * En el celular, con el teclado abierto la hoja queda justo encima de él y baja de alto para caber
 * en lo visible (useTeclado). No se usa el ajuste de vaul (`repositionInputs`): no cuenta el
 * desplazamiento que el navegador hace al enfocar un campo y subía la hoja fuera de la pantalla.
 * La hoja solo se cierra arrastrando su barra (`handleOnly`), con Escape, con el botón o tocando
 * fuera: deslizar el dedo sobre el contenido lo desplaza, nunca cierra la hoja.
 * Al abrir, el foco va al primer control (vaul lo hace solo con `autoFocus`); Escape y clic en
 * el velo cierran, y el foco vuelve al cerrar (RNF-06). Al cambiar de pantalla se desmonta con
 * la página (RF-SIS-06).
 */
export default function Modal({
    abierto,
    onCerrar,
    titulo,
    descripcion,
    children,
    acciones,
    rol = 'dialog',
    amplio = false,
}: Props) {
    const escritorio = useEsEscritorio();
    const teclado = useTeclado(abierto && !escritorio);
    const cambiar = (abiertoAhora: boolean) => {
        if (!abiertoAhora) {
            onCerrar();
        }
    };
    // Sin descripción, Radix pide decirlo explícitamente con aria-describedby={undefined}.
    const sinDescripcion = descripcion ? {} : { 'aria-describedby': undefined };

    if (escritorio) {
        return (
            <Dialog open={abierto} onOpenChange={cambiar}>
                <DialogContent
                    role={rol}
                    className={cn(
                        'flex max-h-[calc(100dvh-2rem)] flex-col rounded-2xl',
                        amplio ? 'sm:max-w-3xl' : 'sm:max-w-[560px]',
                    )}
                    {...sinDescripcion}
                >
                    <DialogHeader>
                        <DialogTitle>{titulo}</DialogTitle>
                        {descripcion && (
                            <DialogDescription>{descripcion}</DialogDescription>
                        )}
                    </DialogHeader>
                    {children && (
                        // -mx/px: el anillo de foco de los campos no se corta en el borde del desplazamiento.
                        <div
                            data-slot="modal-cuerpo"
                            className="-mx-6 min-h-0 flex-1 overflow-y-auto px-6 py-1"
                        >
                            {children}
                        </div>
                    )}
                    {acciones && (
                        <DialogFooter className="gap-2">
                            {acciones}
                        </DialogFooter>
                    )}
                </DialogContent>
            </Dialog>
        );
    }

    return (
        <Drawer
            open={abierto}
            onOpenChange={cambiar}
            autoFocus
            repositionInputs={false}
            handleOnly
        >
            <DrawerContent
                role={rol}
                className="max-h-[92dvh] pb-[env(safe-area-inset-bottom)]"
                style={
                    teclado.alto > 0
                        ? {
                              bottom: teclado.alto,
                              // Nunca más que el 92dvh de la clase.
                              maxHeight: Math.min(
                                  teclado.visible - 16,
                                  Math.round(window.innerHeight * 0.92),
                              ),
                          }
                        : undefined
                }
                {...sinDescripcion}
            >
                <DrawerHeader className="text-left">
                    <DrawerTitle>{titulo}</DrawerTitle>
                    {descripcion && (
                        <DrawerDescription>{descripcion}</DrawerDescription>
                    )}
                </DrawerHeader>
                {children && (
                    <div
                        data-slot="modal-cuerpo"
                        className={
                            acciones
                                ? 'overflow-y-auto px-4'
                                : 'overflow-y-auto px-4 pb-4'
                        }
                    >
                        {children}
                    </div>
                )}
                {acciones && (
                    <DrawerFooter className="flex-row justify-end gap-2">
                        {acciones}
                    </DrawerFooter>
                )}
            </DrawerContent>
        </Drawer>
    );
}
