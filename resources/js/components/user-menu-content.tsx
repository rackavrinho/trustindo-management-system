import { Link } from '@inertiajs/react';
import { LogOut, Settings } from 'lucide-react';
import {
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { edit } from '@/routes/profile';
import type { User } from '@/types';

type Props = {
    user: User;
    roleLabel: string;
    tone?: 'default' | 'sidebar';
    onRequestLogout: () => void;
};

export function UserMenuContent({
    user,
    roleLabel,
    tone = 'default',
    onRequestLogout,
}: Props) {
    return (
        <>
            <DropdownMenuLabel
                className={`p-0 font-normal ${tone === 'sidebar' ? 'text-sidebar-foreground' : ''}`}
            >
                <div className="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                    <UserInfo
                        user={user}
                        detail={roleLabel || 'Pengguna'}
                        tone={tone}
                        avatarClassName="size-9"
                    />
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator
                className={tone === 'sidebar' ? 'bg-sidebar-border' : undefined}
            />
            <DropdownMenuItem
                asChild
                className={
                    tone === 'sidebar'
                        ? 'cursor-pointer text-sidebar-foreground focus:bg-sidebar-accent focus:text-sidebar-accent-foreground'
                        : 'cursor-pointer'
                }
            >
                <Link
                    className="block w-full cursor-pointer"
                    href={edit()}
                    prefetch="hover"
                >
                    <Settings className="mr-2 size-4" />
                    Profil Saya
                </Link>
            </DropdownMenuItem>
            <DropdownMenuSeparator
                className={tone === 'sidebar' ? 'bg-sidebar-border' : undefined}
            />
            <DropdownMenuItem
                className={
                    tone === 'sidebar'
                        ? 'cursor-pointer text-destructive focus:bg-destructive/10 focus:text-destructive'
                        : 'cursor-pointer text-destructive focus:bg-destructive/10 focus:text-destructive'
                }
                onSelect={() => onRequestLogout()}
                data-test="logout-button"
            >
                <LogOut className="mr-2 size-4 text-destructive" />
                Keluar
            </DropdownMenuItem>
        </>
    );
}
