import { Link, router } from '@inertiajs/react';
import { Command, Search } from 'lucide-react';
import {
    useEffect,
    useId,
    useMemo,
    useRef,
    useState,
    type KeyboardEvent as ReactKeyboardEvent,
} from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { getSettingsNavigation } from '@/lib/settings-navigation';
import type { Auth } from '@/types/auth';

type SearchItem = {
    id: string;
    title: string;
    description: string;
    section: string;
    href: string;
    keywords?: string;
};

function getSearchItems(auth: Auth): SearchItem[] {
    const settingsItems = getSettingsNavigation(auth, '')
        .filter((item): item is typeof item & { href: string } => !!item.href)
        .map((item) => ({
            id: item.id,
            title: item.title,
            description: item.description,
            section: 'Pengaturan',
            href: item.href,
        }));

    return [
        ...(auth.canViewDashboard
            ? [
                  {
                      id: 'dashboard',
                      title: 'Dashboard',
                      description: 'Ringkasan aktivitas workspace.',
                      section: 'Workspace',
                      href: '/dashboard',
                  },
              ]
            : []),
        ...(auth.canViewAiManager
            ? [
                  {
                      id: 'ai',
                      title: 'AI Manager',
                      description: 'Akses workspace AI departemen.',
                      section: 'Workspace',
                      href: '/ai',
                  },
              ]
            : []),
        ...(settingsItems.length > 0
            ? [
                  {
                      id: 'settings-home',
                      title: 'Pengaturan',
                      description:
                          'Buka menu pengaturan yang tersedia untuk akun Anda.',
                      section: 'Workspace',
                      href: '/dashboard?panel=settings',
                  },
              ]
            : []),
        ...settingsItems,
        {
            id: 'account-profile',
            title: 'Profil Pribadi',
            description: 'Perbarui nama dan alamat email.',
            section: 'Akun',
            href: '/settings/profile',
        },
        {
            id: 'account-security',
            title: 'Keamanan Akun',
            description: 'Kata sandi dan autentikasi dua faktor.',
            section: 'Akun',
            href: '/settings/security',
        },
        {
            id: 'account-appearance',
            title: 'Tampilan',
            description: 'Preferensi tema aplikasi.',
            section: 'Akun',
            href: '/settings/appearance',
        },
    ];
}

function filterItems(items: SearchItem[], query: string) {
    const normalized = query.trim().toLocaleLowerCase();
    if (!normalized) return items;

    return items
        .filter((item) =>
            `${item.title} ${item.description} ${item.section} ${item.keywords ?? ''}`
                .toLocaleLowerCase()
                .includes(normalized),
        )
        .sort((first, second) => {
            const firstStarts = first.title
                .toLocaleLowerCase()
                .startsWith(normalized);
            const secondStarts = second.title
                .toLocaleLowerCase()
                .startsWith(normalized);
            return Number(secondStarts) - Number(firstStarts);
        });
}

function SearchResults({
    listId,
    items,
    selectedIndex,
    onHover,
    onSelect,
}: {
    listId: string;
    items: SearchItem[];
    selectedIndex: number;
    onHover: (index: number) => void;
    onSelect: () => void;
}) {
    if (!items.length) {
        return (
            <div id={listId} role="listbox" className="p-2">
                <p
                    role="option"
                    aria-selected={false}
                    className="px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    Tidak ada hasil ditemukan
                </p>
            </div>
        );
    }

    return (
        <ul id={listId} role="listbox" className="p-2">
            {items.map((item, index) => (
                <li key={item.id} role="presentation">
                    <Link
                        href={item.href}
                        prefetch="hover"
                        role="option"
                        aria-selected={index === selectedIndex}
                        onMouseEnter={() => onHover(index)}
                        onClick={onSelect}
                        className={`flex min-w-0 items-center gap-3 rounded-lg px-3 py-2.5 transition-colors ${index === selectedIndex ? 'bg-accent text-accent-foreground' : 'text-foreground hover:bg-accent/70'}`}
                    >
                        <span className="flex size-8 shrink-0 items-center justify-center rounded-md bg-primary/10 text-primary">
                            <Search size={15} aria-hidden="true" />
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="block truncate text-sm font-medium">
                                {item.title}
                            </span>
                            <span className="block truncate text-xs text-muted-foreground">
                                {item.description}
                            </span>
                        </span>
                        <span className="hidden shrink-0 text-xs text-muted-foreground sm:block">
                            {item.section}
                        </span>
                    </Link>
                </li>
            ))}
        </ul>
    );
}

export function GlobalSearch({ auth }: { auth: Auth }) {
    const searchId = useId();
    const desktopResultsId = `${searchId}-desktop-results`;
    const mobileResultsId = `${searchId}-mobile-results`;
    const desktopInput = useRef<HTMLInputElement>(null);
    const desktopContainer = useRef<HTMLDivElement>(null);
    const [query, setQuery] = useState('');
    const [isOpen, setIsOpen] = useState(false);
    const [isMobileOpen, setIsMobileOpen] = useState(false);
    const [selectedIndex, setSelectedIndex] = useState(0);
    const allItems = useMemo(() => getSearchItems(auth), [auth]);
    const items = useMemo(
        () => filterItems(allItems, query),
        [allItems, query],
    );

    useEffect(() => {
        const onShortcut = (event: globalThis.KeyboardEvent) => {
            if (
                (event.metaKey || event.ctrlKey) &&
                event.key.toLocaleLowerCase() === 'k'
            ) {
                event.preventDefault();
                if (window.matchMedia('(max-width: 767px)').matches) {
                    setIsMobileOpen(true);
                } else {
                    setIsOpen(true);
                    desktopInput.current?.focus();
                }
            }
        };

        window.addEventListener('keydown', onShortcut);
        return () => window.removeEventListener('keydown', onShortcut);
    }, []);

    useEffect(() => setSelectedIndex(0), [query]);

    const selectItem = () => {
        setIsOpen(false);
        setIsMobileOpen(false);
        setQuery('');
    };

    const handleKeyDown = (event: ReactKeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'Escape') {
            setIsOpen(false);
            setIsMobileOpen(false);
            desktopInput.current?.blur();
            return;
        }

        if (event.key === 'ArrowDown' && items.length) {
            event.preventDefault();
            setSelectedIndex((index) => (index + 1) % items.length);
        }

        if (event.key === 'ArrowUp' && items.length) {
            event.preventDefault();
            setSelectedIndex(
                (index) => (index - 1 + items.length) % items.length,
            );
        }

        if (event.key === 'Enter' && items[selectedIndex]) {
            event.preventDefault();
            router.visit(items[selectedIndex].href);
            selectItem();
        }
    };

    return (
        <>
            <div
                ref={desktopContainer}
                className="relative hidden min-w-0 flex-1 md:block md:max-w-[380px]"
                onBlur={(event) => {
                    if (
                        !event.currentTarget.contains(
                            event.relatedTarget as Node | null,
                        )
                    ) {
                        setIsOpen(false);
                    }
                }}
            >
                <div className="relative">
                    <Search
                        aria-hidden="true"
                        className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-muted-foreground"
                        size={16}
                    />
                    <input
                        ref={desktopInput}
                        type="search"
                        role="combobox"
                        aria-keyshortcuts="Control+K Meta+K"
                        aria-label="Cari menu, halaman, atau fitur"
                        data-has-search-icon="true"
                        aria-expanded={isOpen}
                        aria-controls={desktopResultsId}
                        aria-autocomplete="list"
                        placeholder="Cari menu, halaman, atau fitur..."
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        onFocus={() => setIsOpen(true)}
                        onKeyDown={handleKeyDown}
                        className="h-10 w-full rounded-lg border border-border bg-background pr-16 pl-10 text-sm text-foreground outline-none placeholder:text-muted-foreground focus:border-primary focus:ring-2 focus:ring-primary/15"
                    />
                    <span className="pointer-events-none absolute top-1/2 right-2 flex -translate-y-1/2 items-center gap-1 rounded border border-border bg-card px-1.5 py-0.5 text-[10px] text-muted-foreground">
                        <Command size={11} aria-hidden="true" />K
                    </span>
                </div>
                {isOpen && (
                    <div className="absolute top-full right-0 left-0 z-[60] mt-2 max-h-[min(70vh,26rem)] overflow-y-auto rounded-xl border border-border bg-popover text-popover-foreground shadow-xl">
                        {query.trim() ? (
                            <SearchResults
                                listId={desktopResultsId}
                                items={items}
                                selectedIndex={selectedIndex}
                                onHover={setSelectedIndex}
                                onSelect={selectItem}
                            />
                        ) : (
                            <p className="px-4 py-5 text-sm text-muted-foreground">
                                Mulai ketik nama menu atau halaman.
                            </p>
                        )}
                    </div>
                )}
            </div>

            <button
                type="button"
                aria-label="Buka pencarian"
                aria-keyshortcuts="Control+K Meta+K"
                title="Cari menu, halaman, atau fitur"
                onClick={() => {
                    setIsOpen(false);
                    setIsMobileOpen(true);
                }}
                className="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border text-foreground transition-colors hover:bg-accent md:hidden"
            >
                <Search size={17} />
            </button>

            <Dialog open={isMobileOpen} onOpenChange={setIsMobileOpen}>
                <DialogContent className="top-[18%] max-w-[calc(100%-1rem)] translate-y-0 gap-0 overflow-hidden p-0 sm:max-w-xl">
                    <DialogTitle className="sr-only">
                        Pencarian menu
                    </DialogTitle>
                    <DialogDescription className="sr-only">
                        Cari halaman atau menu yang dapat Anda akses.
                    </DialogDescription>
                    <div className="relative border-b border-divider">
                        <Search
                            aria-hidden="true"
                            className="pointer-events-none absolute top-1/2 left-4 -translate-y-1/2 text-muted-foreground"
                            size={17}
                        />
                        <input
                            autoFocus
                            type="search"
                            role="combobox"
                            aria-keyshortcuts="Control+K Meta+K"
                            aria-label="Cari menu, halaman, atau fitur"
                            data-has-search-icon="true"
                            aria-expanded={isMobileOpen}
                            aria-controls={mobileResultsId}
                            aria-autocomplete="list"
                            placeholder="Cari menu, halaman, atau fitur..."
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            onKeyDown={handleKeyDown}
                            className="h-14 w-full bg-transparent pr-12 pl-12 text-base text-foreground outline-none placeholder:text-muted-foreground"
                        />
                    </div>
                    <div className="max-h-[60vh] overflow-y-auto">
                        {query.trim() ? (
                            <SearchResults
                                listId={mobileResultsId}
                                items={items}
                                selectedIndex={selectedIndex}
                                onHover={setSelectedIndex}
                                onSelect={selectItem}
                            />
                        ) : (
                            <p className="px-4 py-6 text-center text-sm text-muted-foreground">
                                Mulai ketik nama menu atau halaman.
                            </p>
                        )}
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}
