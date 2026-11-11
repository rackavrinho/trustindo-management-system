import { ChevronDown } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { UserMenuContent } from '@/components/user-menu-content';
import { LogoutConfirmationDialog } from '@/components/logout-confirmation-dialog';
import { useIsMobile } from '@/hooks/use-mobile';
import type { User } from '@/types';

type Props = {
    user: User;
    roleLabel: string;
    location: 'header' | 'sidebar';
    collapsed?: boolean;
};

export function UserProfileDropdown({
    user,
    roleLabel,
    location,
    collapsed = false,
}: Props) {
    const [logoutConfirmationOpen, setLogoutConfirmationOpen] = useState(false);
    const triggerRef = useRef<HTMLButtonElement>(null);
    const isMobile = useIsMobile();
    const showSidebarDetails = location === 'sidebar';
    const tone = location === 'sidebar' ? 'sidebar' : 'default';
    const side =
        location === 'header'
            ? 'bottom'
            : isMobile
              ? 'bottom'
              : collapsed
                ? 'right'
                : 'top';

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <button
                        ref={triggerRef}
                        type="button"
                        aria-label={`Profil ${user.name}`}
                        title={
                            location === 'sidebar' && collapsed && !isMobile
                                ? `${user.name} · ${roleLabel || 'Pengguna'}`
                                : undefined
                        }
                        className={
                            location === 'header'
                                ? 'flex min-w-0 items-center gap-2 rounded-xl border border-transparent px-2 py-1.5 text-left text-foreground transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary'
                                : `flex min-h-12 w-full items-center gap-3 rounded-lg px-2 py-2 text-left text-sidebar-foreground transition-colors hover:bg-sidebar-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sidebar-ring ${collapsed ? 'lg:justify-center lg:px-0' : ''}`
                        }
                    >
                        <UserInfo
                            user={user}
                            detail={roleLabel || 'Pengguna'}
                            tone={tone}
                            detailsClassName={
                                location === 'sidebar' && collapsed
                                    ? 'lg:hidden'
                                    : undefined
                            }
                            showDetails={
                                location === 'sidebar' && showSidebarDetails
                            }
                            avatarClassName={
                                location === 'sidebar'
                                    ? 'size-9 border border-sidebar-border'
                                    : 'size-8 border border-border'
                            }
                        />
                        {location === 'header' && (
                            <span className="hidden max-w-36 min-w-0 text-left md:grid">
                                <span className="block truncate text-[13px] leading-tight font-semibold">
                                    {user.name}
                                </span>
                                <span className="block truncate text-xs leading-tight text-muted-foreground">
                                    {roleLabel || 'Pengguna'}
                                </span>
                            </span>
                        )}
                        {location === 'sidebar' && showSidebarDetails && (
                            <ChevronDown
                                aria-hidden="true"
                                className={`size-4 shrink-0 ${collapsed ? 'lg:hidden' : ''}`}
                            />
                        )}
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    side={side}
                    align={location === 'header' ? 'end' : 'start'}
                    sideOffset={8}
                    className={
                        location === 'sidebar'
                            ? 'z-[100] w-60 border-sidebar-border bg-sidebar text-sidebar-foreground'
                            : 'z-[100] w-60'
                    }
                >
                    <UserMenuContent
                        user={user}
                        roleLabel={roleLabel}
                        tone={tone}
                        onRequestLogout={() => setLogoutConfirmationOpen(true)}
                    />
                </DropdownMenuContent>
            </DropdownMenu>
            <LogoutConfirmationDialog
                open={logoutConfirmationOpen}
                onOpenChange={setLogoutConfirmationOpen}
                restoreFocus={() => triggerRef.current?.focus()}
            />
        </>
    );
}
