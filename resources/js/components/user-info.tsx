import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { CircleUserRound } from 'lucide-react';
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
    return (
        <>
            <Avatar className={avatarClassName}>
                <AvatarImage src={user.avatar} alt={user.name} />
                <AvatarFallback
                    className={
                        tone === 'sidebar'
                            ? 'rounded-full bg-white/10 text-[#cbd5e1]'
                            : 'rounded-full bg-[#e8edf7] text-[#43516b] dark:bg-[#2b313b] dark:text-[#e2e8f0]'
                    }
                >
                    <CircleUserRound aria-hidden="true" className="size-5" />
                </AvatarFallback>
            </Avatar>
            {showDetails && (
                <div
                    className={`grid min-w-0 flex-1 text-left text-sm leading-tight ${detailsClassName ?? ''}`}
                >
                    <span className="truncate font-medium">{user.name}</span>
                    {detail && (
                        <span
                            className={`truncate text-xs ${tone === 'sidebar' ? 'text-[#94a3c4]' : 'text-muted-foreground'}`}
                        >
                            {detail}
                        </span>
                    )}
                </div>
            )}
        </>
    );
}
