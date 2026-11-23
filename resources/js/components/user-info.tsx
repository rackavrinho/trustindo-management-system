import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import type { User } from '@/types';

export function UserInfo({
    user,
    detail,
    avatarClassName,
    detailsClassName,
    tone = 'default',
    showDetails = true,
}: {
    user: User;
    detail?: string;
    avatarClassName?: string;
    detailsClassName?: string;
    tone?: 'default' | 'sidebar';
    showDetails?: boolean;
}) {
    const initials = user.name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0])
        .join('')
        .toUpperCase();

    return (
        <>
            <Avatar className={avatarClassName}>
                <AvatarImage src={user.avatar} alt={user.name} />
                <AvatarFallback
                    className={
                        tone === 'sidebar'
                            ? 'rounded-full bg-sidebar-accent font-semibold text-sidebar-foreground'
                            : 'rounded-full bg-muted font-semibold text-muted-foreground'
                    }
                >
                    {initials || '?'}
                </AvatarFallback>
            </Avatar>
            {showDetails && (
                <div
                    className={`grid min-w-0 flex-1 text-left text-sm leading-tight ${detailsClassName ?? ''}`}
                >
                    <span className="truncate font-medium">{user.name}</span>
                    {detail && (
                        <span className="truncate text-xs text-muted-foreground">
                            {detail}
                        </span>
                    )}
                </div>
            )}
        </>
    );
}
