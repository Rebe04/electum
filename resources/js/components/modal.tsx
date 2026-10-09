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

type Props = {
    abierto: boolean;
    onCerrar: () => void;
    titulo: string;
    descripcion?: string;
    children?: ReactNode;
    acciones?: ReactNode;
    rol?: 'dialog' | 'alertdialog';
};

/**
 * Modal responsivo (doc 06 §2 y §4): bottom sheet en móvil, Dialog centrado desde 640 px.
 * Radix/vaul dan foco al primer control, Escape y clic en el velo cierran, y el foco vuelve
 * al cerrar (RNF-06). Al cambiar de pantalla se desmonta con la página (RF-SIS-06).
 */
export default function Modal({
    abierto,
    onCerrar,
    titulo,
    descripcion,
    children,
    acciones,
    rol = 'dialog',
}: Props) {
    const escritorio = useEsEscritorio();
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
                    className="max-w-[560px] rounded-2xl"
                    {...sinDescripcion}
                >
                    <DialogHeader>
                        <DialogTitle>{titulo}</DialogTitle>
                        {descripcion && (
                            <DialogDescription>{descripcion}</DialogDescription>
                        )}
                    </DialogHeader>
                    {children}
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
        <Drawer open={abierto} onOpenChange={cambiar}>
            <DrawerContent
                role={rol}
                className="max-h-[92vh]"
                {...sinDescripcion}
            >
                <DrawerHeader className="text-left">
                    <DrawerTitle>{titulo}</DrawerTitle>
                    {descripcion && (
                        <DrawerDescription>{descripcion}</DrawerDescription>
                    )}
                </DrawerHeader>
                {children && (
                    <div className="overflow-y-auto px-4">{children}</div>
                )}
                {acciones && (
                    <DrawerFooter className="flex-row justify-end gap-2 pb-[max(1rem,env(safe-area-inset-bottom))]">
                        {acciones}
                    </DrawerFooter>
                )}
            </DrawerContent>
        </Drawer>
    );
}
