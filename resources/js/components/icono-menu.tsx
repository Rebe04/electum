import {
    CalendarDays,
    ChartColumn,
    CircleHelp,
    CircleUser,
    ClipboardList,
    Copy,
    History,
    House,
    LayoutGrid,
    ListTree,
    Map,
    MapPin,
    MessagesSquare,
    Package,
    PackageCheck,
    ShieldCheck,
    UserPlus,
    UsersRound,
    Vote,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

const ICONOS: Record<string, LucideIcon> = {
    inicio: House,
    registrar: UserPlus,
    registros: ClipboardList,
    duplicados: Copy,
    testigos: ShieldCheck,
    diae: Vote,
    informes: ChartColumn,
    mapa: Map,
    almacen: Package,
    misinsumos: PackageCheck,
    agenda: CalendarDays,
    consultas: MessagesSquare,
    usuarios: UsersRound,
    listas: ListTree,
    auditoria: History,
    mesas: LayoutGrid,
    misbarrios: MapPin,
    ayuda: CircleHelp,
    cuenta: CircleUser,
};

type Props = { id: string; className?: string };

/** Ícono de una pantalla del menú (doc 06 §3); decorativo: el rótulo va al lado. */
export default function IconoMenu({ id, className }: Props) {
    const Icono = ICONOS[id] ?? CircleUser;

    return <Icono aria-hidden="true" className={className} />;
}
