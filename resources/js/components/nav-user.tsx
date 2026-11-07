import { usePage } from '@inertiajs/react';
import { UserProfileDropdown } from '@/components/user-profile-dropdown';
import {
    SidebarMenu,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import type { Auth } from '@/types/auth';

export function NavUser() {
    const { auth } = usePage<{ auth: Auth }>().props;
    const { state } = useSidebar();

    if (!auth.user) {
        return null;
    }

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <UserProfileDropdown
                    location="sidebar"
                    user={auth.user}
                    roleLabel={auth.roleLabel}
                    collapsed={state === 'collapsed'}
                />
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
