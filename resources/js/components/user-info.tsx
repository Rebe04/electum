import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import type { Usuario } from '@/types';

export function UserInfo({
    user,
    mostrarUsuario = false,
}: {
    user: Usuario;
    mostrarUsuario?: boolean;
}) {
    const getInitials = useInitials();

    return (
        <>
            <Avatar className="h-8 w-8 overflow-hidden rounded-full">
                <AvatarFallback className="rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white">
                    {getInitials(user.nombre)}
                </AvatarFallback>
            </Avatar>
            <div className="grid flex-1 text-left text-sm leading-tight">
                <span className="truncate font-medium">{user.nombre}</span>
                {mostrarUsuario && (
                    <span className="truncate text-xs text-muted-foreground">
                        {user.usuario}
                    </span>
                )}
            </div>
        </>
    );
}
