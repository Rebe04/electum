import type { ReactNode } from 'react';

export default function AppLayout({ children }: { children: ReactNode }) {
    return <main className="mx-auto max-w-[1180px] p-4">{children}</main>;
}
