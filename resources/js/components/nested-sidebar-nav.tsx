import { Link, usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { LucideIcon } from 'lucide-react';

export type NestedSidebarItem = {
    id: string;
    label: string;
    icon: LucideIcon;
    href?: string;
    status?: string;
    children?: NestedSidebarItem[];
};

type Props = {
    item: NestedSidebarItem;
    collapsed: boolean;
    onNavigate: () => void;
};

function matchesPath(pathname: string, href: string): boolean {
    return pathname === href || pathname.startsWith(`${href}/`);
}

function hasActiveDescendant(
    item: NestedSidebarItem,
    pathname: string,
): boolean {
    return Boolean(
        (item.href && matchesPath(pathname, item.href)) ||
        item.children?.some((child) => hasActiveDescendant(child, pathname)),
    );
}

function activeBranchIds(
    item: NestedSidebarItem,
    pathname: string,
    branchIds: string[] = [],
): string[] {
    const isOwnRouteActive = Boolean(
        item.children?.length && item.href && matchesPath(pathname, item.href),
    );
    const hasActiveChild = Boolean(
        item.children?.some((child) => hasActiveDescendant(child, pathname)),
    );
    if (!isOwnRouteActive && !hasActiveChild) {
        return branchIds;
    }

    branchIds.push(item.id);
    item.children?.forEach((child) =>
        activeBranchIds(child, pathname, branchIds),
    );

    return branchIds;
}

export function NestedSidebarNav({ item, collapsed, onNavigate }: Props) {
    const { url } = usePage();
    const pathname = url.split('?')[0];
    const [expanded, setExpanded] = useState<Set<string>>(
        () => new Set(activeBranchIds(item, pathname)),
    );

    useEffect(() => {
        const activeIds = activeBranchIds(item, pathname);
        if (activeIds.length) {
            setExpanded((current) => new Set([...current, ...activeIds]));
        }
    }, [item, pathname]);

    const toggle = (id: string) => {
        setExpanded((current) => {
            const next = new Set(current);
            if (next.has(id)) next.delete(id);
            else next.add(id);
            return next;
        });
    };

    const renderItem = (node: NestedSidebarItem, depth: number) => {
        const Icon = node.icon;
        const hasChildren = Boolean(node.children?.length);
        const isActive = Boolean(node.href && matchesPath(pathname, node.href));
        const isExpanded = expanded.has(node.id);
        const isDepartment = depth === 0;
        const baseClass =
            'flex min-h-11 min-w-0 items-center gap-2.5 rounded-lg transition-colors';
        const indentClass = collapsed
            ? 'lg:mx-auto lg:size-10 lg:justify-center lg:gap-0 lg:px-0'
            : depth === 0
              ? 'w-full px-3 py-[10px]'
              : depth === 1
                ? 'ml-2 w-[calc(100%-0.5rem)] px-2.5 py-2'
                : 'ml-4 w-[calc(100%-1rem)] px-2.5 py-2';
        const title = collapsed ? node.label : undefined;

        if (hasChildren && node.href) {
            return (
                <div key={node.id}>
                    <div
                        className={`${baseClass} ${indentClass} ${isActive ? 'sidebar-parent-active' : 'sidebar-parent-inactive'}`}
                    >
                        <Link
                            href={node.href}
                            prefetch="hover"
                            aria-current={isActive ? 'page' : undefined}
                            onClick={onNavigate}
                            title={title}
                            className="flex min-w-0 flex-1 items-center gap-2.5"
                        >
                            <Icon
                                aria-hidden="true"
                                className="shrink-0"
                                size={16}
                                strokeWidth={1.8}
                            />
                            <span
                                className={`min-w-0 flex-1 ${collapsed ? 'lg:hidden' : ''}`}
                            >
                                {node.label}
                            </span>
                        </Link>
                        <button
                            type="button"
                            aria-label={`Tampilkan submenu ${node.label}`}
                            aria-expanded={isExpanded}
                            aria-controls={`${node.id}-submenu`}
                            title={title}
                            onClick={() => toggle(node.id)}
                            className="flex size-6 shrink-0 items-center justify-center rounded-md hover:bg-muted"
                        >
                            <ChevronDown
                                aria-hidden="true"
                                size={14}
                                className={`transition-transform ${isExpanded ? 'rotate-180' : ''}`}
                            />
                        </button>
                    </div>
                    {isExpanded && (
                        <div
                            id={`${node.id}-submenu`}
                            className={`sidebar-divider mt-1 mb-2 space-y-1 border-l pl-2 ${collapsed ? 'ml-4 lg:ml-0 lg:border-l-0' : 'ml-4'}`}
                        >
                            {node.children?.map((child) =>
                                renderItem(child, depth + 1),
                            )}
                        </div>
                    )}
                </div>
            );
        }

        if (hasChildren) {
            return (
                <div key={node.id}>
                    <button
                        type="button"
                        aria-label={node.label}
                        aria-expanded={isExpanded}
                        aria-controls={`${node.id}-submenu`}
                        title={title}
                        onClick={() => toggle(node.id)}
                        className={`${baseClass} ${indentClass} text-left ${isDepartment ? 'type-sidebar-menu' : 'type-sidebar-submenu'} ${isActive ? 'sidebar-parent-active' : 'sidebar-parent-inactive'}`}
                    >
                        <Icon
                            aria-hidden="true"
                            className="shrink-0"
                            size={isDepartment ? 16 : 15}
                            strokeWidth={1.8}
                        />
                        <span
                            className={`min-w-0 flex-1 ${collapsed ? 'lg:hidden' : ''}`}
                        >
                            {node.label}
                        </span>
                        <ChevronDown
                            aria-hidden="true"
                            size={14}
                            className={`shrink-0 transition-transform ${isExpanded ? 'rotate-180' : ''} ${collapsed ? 'lg:hidden' : ''}`}
                        />
                    </button>
                    {isExpanded && (
                        <div
                            id={`${node.id}-submenu`}
                            className={`sidebar-divider mt-1 mb-2 space-y-1 border-l pl-2 ${collapsed ? 'ml-4 lg:ml-0 lg:border-l-0' : 'ml-4'}`}
                        >
                            {node.children?.map((child) =>
                                renderItem(child, depth + 1),
                            )}
                        </div>
                    )}
                </div>
            );
        }

        const leafClass = `${baseClass} ${indentClass} ${isActive ? 'sidebar-subnav-active font-semibold' : 'sidebar-subnav-inactive'}`;
        const content = (
            <>
                <Icon
                    aria-hidden="true"
                    className="shrink-0"
                    size={15}
                    strokeWidth={1.8}
                />
                <span
                    className={`min-w-0 flex-1 leading-snug whitespace-normal ${collapsed ? 'lg:hidden' : ''}`}
                >
                    {node.label}
                </span>
                {!node.href && (
                    <span
                        className={`sidebar-item-status shrink-0 text-[10px] ${collapsed ? 'lg:hidden' : ''}`}
                    >
                        {node.status ?? 'Belum tersedia'}
                    </span>
                )}
            </>
        );

        if (node.href) {
            return (
                <Link
                    key={node.id}
                    href={node.href}
                    prefetch="hover"
                    aria-current={isActive ? 'page' : undefined}
                    aria-label={node.label}
                    title={title}
                    onClick={onNavigate}
                    className={leafClass}
                >
                    {content}
                </Link>
            );
        }

        return (
            <div
                key={node.id}
                aria-disabled="true"
                aria-label={`${node.label}: ${node.status ?? 'Belum tersedia'}`}
                title={
                    collapsed
                        ? `${node.label}: ${node.status ?? 'Belum tersedia'}`
                        : undefined
                }
                className={`${leafClass} cursor-not-allowed opacity-80`}
            >
                {content}
            </div>
        );
    };

    return <div>{renderItem(item, 0)}</div>;
}
