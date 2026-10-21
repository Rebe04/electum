import Chip from '@/components/chip';
import type { FilaExistencia } from '@/types/almacen';

/** "Agotado", "Quedan pocas" o "Inactivo" (RF-ALM-02); nada si el insumo está normal. */
export default function ChipInsumo({
    insumo,
}: {
    insumo: Pick<FilaExistencia, 'estado' | 'activo'>;
}) {
    if (!insumo.activo) {
        return <Chip variante="sinmesa">Inactivo</Chip>;
    }

    if (insumo.estado === 'agotado') {
        return <Chip variante="mal">Agotado</Chip>;
    }

    if (insumo.estado === 'pocas') {
        return <Chip variante="dup">Quedan pocas</Chip>;
    }

    return null;
}
