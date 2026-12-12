import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';

type Props = {
    label: string;
    icon: LucideIcon;
    href: string;
};

export function TableRowAction({ label, icon: Icon, href }: Props) {
    return (
        <Button
            asChild
            variant="ghost"
            size="icon"
            title={label}
            aria-label={label}
            className="size-9 transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring"
        >
            <Link href={href}>
                <Icon aria-hidden="true" className="size-4" />
            </Link>
        </Button>
    );
}
