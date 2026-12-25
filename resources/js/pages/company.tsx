import { Head, useForm, usePage } from '@inertiajs/react';
import {
    Building2,
    FileImage,
    ImageUp,
    Mail,
    PanelsTopLeft,
    Palette,
    Phone,
} from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Field, PageTitle } from '@/components/workspace';

type Profile = {
    name: string;
    short_name: string | null;
    address: string | null;
    email: string | null;
    phone: string | null;
    whatsapp: string | null;
    website: string | null;
    tax_id: string | null;
    registration_id: string | null;
    logo_url: string | null;
    document_logo_path: string | null;
    app_icon_path: string | null;
    favicon_path: string | null;
    app_tagline: string | null;
    version: number;
};

type ProfileForm = {
    name: string;
    short_name: string;
    address: string;
    email: string;
    phone: string;
    whatsapp: string;
    website: string;
    tax_id: string;
    registration_id: string;
    logo_url: string;
    app_tagline: string;
    document_logo: File | null;
    app_icon: File | null;
    favicon: File | null;
    reset_app_icon: boolean;
    reset_favicon: boolean;
    version: number;
};

type TextField = keyof Omit<
    ProfileForm,
    | 'document_logo'
    | 'app_icon'
    | 'favicon'
    | 'reset_app_icon'
    | 'reset_favicon'
    | 'version'
>;

const legalFields: { key: TextField; label: string }[] = [
    { key: 'website', label: 'Website' },
    { key: 'tax_id', label: 'NPWP' },
    { key: 'registration_id', label: 'NIB' },
    { key: 'logo_url', label: 'Referensi URL logo (HTTPS)' },
];

function FieldError({ message }: { message?: string }) {
    return message ? (
        <p className="mt-1 text-sm text-destructive" role="alert">
            {message}
        </p>
    ) : null;
}

function Section({
    title,
    description,
    icon: Icon,
    children,
}: {
    title: string;
    description: string;
    icon: typeof Building2;
    children: React.ReactNode;
}) {
    return (
        <Card className="overflow-hidden rounded-xl border-border bg-card shadow-sm">
            <CardHeader className="flex flex-row items-start gap-4 space-y-0 px-6 py-5">
                <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                    <Icon className="size-5" aria-hidden="true" />
                </span>
                <div className="min-w-0">
                    <CardTitle className="text-base">{title}</CardTitle>
                    <CardDescription className="mt-1">
                        {description}
                    </CardDescription>
                </div>
            </CardHeader>
            <CardContent className="border-t border-border px-6 py-6">
                {children}
            </CardContent>
        </Card>
    );
}

function ImagePreview({
    src,
    alt,
    className = '',
}: {
    src: string;
    alt: string;
    className?: string;
}) {
    return (
        <img
            src={src}
            alt={alt}
            className={`shrink-0 rounded-lg border bg-background object-contain p-1 ${className || 'size-12'}`}
        />
    );
}

export default function Company({
    profile,
    mainLogoUrl,
    documentLogoUrl,
    canEdit,
}: {
    profile: Profile;
    mainLogoUrl: string;
    documentLogoUrl: string;
    canEdit: boolean;
}) {
    const form = useForm<ProfileForm>({
        name: profile.name ?? '',
        short_name: profile.short_name ?? '',
        address: profile.address ?? '',
        email: profile.email ?? '',
        phone: profile.phone ?? '',
        whatsapp: profile.whatsapp ?? '',
        website: profile.website ?? '',
        tax_id: profile.tax_id ?? '',
        registration_id: profile.registration_id ?? '',
        logo_url: profile.logo_url ?? '',
        app_tagline: profile.app_tagline ?? '',
        document_logo: null,
        app_icon: null,
        favicon: null,
        reset_app_icon: false,
        reset_favicon: false,
        version: profile.version,
    });
    const { companyBranding } = usePage<{
        companyBranding: {
            name: string;
            app_tagline: string | null;
            app_icon_url: string;
            favicon_url: string;
            favicon_type: string;
        };
    }>().props;
    const [activeTab, setActiveTab] = useState<'profile' | 'appearance'>(
        'profile',
    );
    const [savedCompanyName, setSavedCompanyName] = useState(profile.name);
    const [savedCompanyShortName, setSavedCompanyShortName] = useState(
        profile.short_name ?? '',
    );
    const [summaryLogoFailed, setSummaryLogoFailed] = useState(false);
    const [localDocumentLogoUrl, setLocalDocumentLogoUrl] = useState<
        string | null
    >(null);
    const [localAppIconUrl, setLocalAppIconUrl] = useState<string | null>(null);
    const [localFaviconUrl, setLocalFaviconUrl] = useState<string | null>(null);

    const syncTabFromHash = useCallback(() => {
        if (window.location.hash === '#appearance') {
            setActiveTab('appearance');
        } else {
            setActiveTab('profile');
            if (
                window.location.hash !== '' &&
                window.location.hash !== '#profile'
            ) {
                window.history.replaceState(
                    window.history.state,
                    '',
                    `${window.location.pathname}${window.location.search}#profile`,
                );
            }
        }
    }, []);

    useEffect(() => {
        syncTabFromHash();
        window.addEventListener('hashchange', syncTabFromHash);
        window.addEventListener('popstate', syncTabFromHash);

        return () => {
            window.removeEventListener('hashchange', syncTabFromHash);
            window.removeEventListener('popstate', syncTabFromHash);
        };
    }, [syncTabFromHash]);

    const selectTab = (tab: 'profile' | 'appearance') => {
        setActiveTab(tab);
        window.history.pushState(
            window.history.state,
            '',
            `${window.location.pathname}${window.location.search}#${tab}`,
        );
    };

    useEffect(() => {
        if (!form.data.document_logo) {
            setLocalDocumentLogoUrl(null);
            return;
        }

        const url = URL.createObjectURL(form.data.document_logo);
        setLocalDocumentLogoUrl(url);
        return () => URL.revokeObjectURL(url);
    }, [form.data.document_logo]);

    useEffect(() => {
        if (!form.data.app_icon) {
            setLocalAppIconUrl(null);
            return;
        }

        const url = URL.createObjectURL(form.data.app_icon);
        setLocalAppIconUrl(url);
        return () => URL.revokeObjectURL(url);
    }, [form.data.app_icon]);

    useEffect(() => {
        if (!form.data.favicon) {
            setLocalFaviconUrl(null);
            return;
        }

        const url = URL.createObjectURL(form.data.favicon);
        setLocalFaviconUrl(url);
        return () => URL.revokeObjectURL(url);
    }, [form.data.favicon]);

    const previewAppIconUrl = form.data.reset_app_icon
        ? '/brand/trustindo-icon-blue-green.png'
        : (localAppIconUrl ?? companyBranding.app_icon_url);
    const previewFaviconUrl = form.data.reset_favicon
        ? '/favicon.png?v=4'
        : (localFaviconUrl ?? companyBranding.favicon_url);
    const previewSidebarText = form.data.app_tagline || savedCompanyName;

    const field = (
        key: TextField,
        label: string,
        options: {
            full?: boolean;
            multiline?: boolean;
            type?: string;
            placeholder?: string;
        } = {},
    ) => (
        <Field key={key} label={label} error={form.errors[key]}>
            {options.multiline ? (
                <textarea
                    className="field min-h-24"
                    disabled={!canEdit}
                    value={form.data[key]}
                    onChange={(event) => form.setData(key, event.target.value)}
                />
            ) : (
                <input
                    className="field"
                    disabled={!canEdit}
                    type={options.type ?? 'text'}
                    value={form.data[key]}
                    placeholder={options.placeholder}
                    onChange={(event) => form.setData(key, event.target.value)}
                />
            )}
        </Field>
    );

    const reset = () => {
        if (activeTab === 'profile') {
            form.reset(
                'name',
                'short_name',
                'address',
                'email',
                'phone',
                'whatsapp',
                'website',
                'tax_id',
                'registration_id',
                'logo_url',
            );
        } else {
            form.reset(
                'app_tagline',
                'document_logo',
                'app_icon',
                'favicon',
                'reset_app_icon',
                'reset_favicon',
            );
            setLocalDocumentLogoUrl(null);
            setLocalAppIconUrl(null);
            setLocalFaviconUrl(null);
        }
        form.clearErrors();
    };

    const saveCurrentTab = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const submittedTab = activeTab;
        form.transform((data) =>
            submittedTab === 'profile'
                ? {
                      name: data.name,
                      short_name: data.short_name,
                      address: data.address,
                      email: data.email,
                      phone: data.phone,
                      whatsapp: data.whatsapp,
                      website: data.website,
                      tax_id: data.tax_id,
                      registration_id: data.registration_id,
                      logo_url: data.logo_url,
                      version: data.version,
                      _method: 'PUT',
                  }
                : {
                      name: savedCompanyName,
                      app_tagline: data.app_tagline,
                      document_logo: data.document_logo,
                      app_icon: data.app_icon,
                      favicon: data.favicon,
                      reset_app_icon: data.reset_app_icon,
                      reset_favicon: data.reset_favicon,
                      version: data.version,
                      _method: 'PUT',
                  },
        );
        form.post('/perusahaan/profil', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                const nextVersion = form.data.version + 1;
                if (submittedTab === 'profile') {
                    setSavedCompanyName(form.data.name);
                    setSavedCompanyShortName(form.data.short_name);
                    form.setDefaults({
                        name: form.data.name,
                        short_name: form.data.short_name,
                        address: form.data.address,
                        email: form.data.email,
                        phone: form.data.phone,
                        whatsapp: form.data.whatsapp,
                        website: form.data.website,
                        tax_id: form.data.tax_id,
                        registration_id: form.data.registration_id,
                        logo_url: form.data.logo_url,
                        version: nextVersion,
                    });
                } else {
                    form.setDefaults({
                        name: savedCompanyName,
                        app_tagline: form.data.app_tagline,
                        document_logo: null,
                        app_icon: null,
                        favicon: null,
                        reset_app_icon: false,
                        reset_favicon: false,
                        version: nextVersion,
                    });
                    form.setData('document_logo', null);
                    form.setData('app_icon', null);
                    form.setData('favicon', null);
                    form.setData('reset_app_icon', false);
                    form.setData('reset_favicon', false);
                    setLocalDocumentLogoUrl(null);
                    setLocalAppIconUrl(null);
                    setLocalFaviconUrl(null);
                }
                form.setData('version', nextVersion);
            },
            onFinish: () => form.transform((data) => data),
        });
    };

    return (
        <>
            <Head title="Profil Perusahaan" />
            <PageTitle
                title="Profil Perusahaan"
                description="Identitas dan tampilan perusahaan yang digunakan pada sistem."
            />

            <nav
                className="mb-6 flex w-fit max-w-full rounded-lg border border-border bg-card p-1"
                aria-label="Navigasi profil perusahaan"
            >
                <a
                    href="#profile"
                    aria-current={activeTab === 'profile' ? 'page' : undefined}
                    onClick={(event) => {
                        event.preventDefault();
                        selectTab('profile');
                    }}
                    className={`inline-flex items-center gap-2 rounded-md px-5 py-2 text-sm font-medium ring-1 ring-inset focus-visible:outline-2 focus-visible:outline-ring ${activeTab === 'profile' ? 'bg-primary/10 text-primary ring-primary/20' : 'text-muted-foreground ring-transparent hover:bg-muted hover:text-foreground'}`}
                >
                    <Building2 className="size-4" /> Profil
                </a>
                <a
                    href="#appearance"
                    aria-current={
                        activeTab === 'appearance' ? 'page' : undefined
                    }
                    onClick={(event) => {
                        event.preventDefault();
                        selectTab('appearance');
                    }}
                    className={`inline-flex items-center gap-2 rounded-md px-5 py-2 text-sm font-medium ring-1 ring-inset focus-visible:outline-2 focus-visible:outline-ring ${activeTab === 'appearance' ? 'bg-primary/10 text-primary ring-primary/20' : 'text-muted-foreground ring-transparent hover:bg-muted hover:text-foreground'}`}
                >
                    <Palette className="size-4" /> Tampilan
                </a>
            </nav>

            <form
                className="grid min-w-0 gap-6 pb-6 xl:grid-cols-[280px_minmax(0,1fr)] xl:gap-7"
                onSubmit={saveCurrentTab}
            >
                <aside className="min-w-0">
                    <Card className="xl:sticky xl:top-6">
                        <CardContent className="flex flex-col items-center gap-4 pt-6 text-center">
                            <div className="flex size-24 items-center justify-center overflow-hidden rounded-xl border border-border bg-background p-3">
                                {summaryLogoFailed ? (
                                    <Building2
                                        className="size-10 text-primary"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <img
                                        src={mainLogoUrl}
                                        alt="Logo perusahaan"
                                        className="max-h-full max-w-full object-contain"
                                        onError={() =>
                                            setSummaryLogoFailed(true)
                                        }
                                    />
                                )}
                            </div>
                            <div className="min-w-0 space-y-1">
                                <h2 className="text-lg font-semibold break-words">
                                    {form.data.name || 'Belum diisi'}
                                </h2>
                                <p className="flex items-center justify-center gap-2 text-sm break-all text-muted-foreground">
                                    <Mail className="size-4 shrink-0" />
                                    {form.data.email || 'Email belum diisi'}
                                </p>
                            </div>
                            <Badge className="rounded-full border-primary/20 bg-primary/10 text-primary">
                                Profil Perusahaan
                            </Badge>
                            <div className="w-full space-y-2 border-t border-border pt-4 text-left text-sm">
                                <p className="flex items-center gap-2 text-muted-foreground">
                                    <Phone className="size-4 shrink-0" />
                                    {form.data.phone || 'Telepon belum diisi'}
                                </p>
                                <p className="flex items-center gap-2 text-muted-foreground">
                                    <Phone className="size-4 shrink-0" />
                                    WhatsApp:{' '}
                                    {form.data.whatsapp || 'Belum diisi'}
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                </aside>
                <div className="min-w-0 space-y-6">
                    {activeTab === 'profile' ? (
                        <>
                            <Section
                                title="Identitas Perusahaan"
                                description="Nama, alamat, dan kontak perusahaan"
                                icon={Building2}
                            >
                                <div className="grid gap-x-6 gap-y-6 md:grid-cols-2">
                                    {field('name', 'Nama resmi perusahaan')}
                                    {field(
                                        'short_name',
                                        'Nama singkat / merek',
                                    )}
                                    <div className="md:col-span-2">
                                        {field('address', 'Alamat kantor', {
                                            multiline: true,
                                        })}
                                    </div>
                                    {field('phone', 'Nomor telepon', {
                                        placeholder:
                                            'Contoh: +62 812-3456-7890',
                                    })}
                                    {field(
                                        'whatsapp',
                                        'Nomor WhatsApp perusahaan',
                                        {
                                            placeholder:
                                                'Contoh: +62 812-3456-7890',
                                        },
                                    )}
                                    <div className="md:col-span-2">
                                        {field('email', 'Email perusahaan', {
                                            type: 'email',
                                        })}
                                    </div>
                                </div>
                                <details className="mt-6 rounded-xl border border-border bg-muted/20 p-5">
                                    <summary className="cursor-pointer font-medium">
                                        Informasi legal dan digital lainnya
                                    </summary>
                                    <div className="mt-5 grid gap-5 md:grid-cols-2">
                                        {legalFields.map(({ key, label }) =>
                                            field(key, label, {
                                                type:
                                                    key === 'website' ||
                                                    key === 'logo_url'
                                                        ? 'url'
                                                        : 'text',
                                            }),
                                        )}
                                    </div>
                                </details>
                            </Section>
                            <FieldError message={form.errors.version} />
                            <div className="flex flex-col gap-2 sm:flex-row sm:justify-end">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={!canEdit || form.processing}
                                    onClick={reset}
                                >
                                    Batalkan
                                </Button>
                                {canEdit && (
                                    <Button
                                        type="submit"
                                        disabled={form.processing}
                                    >
                                        {form.processing
                                            ? 'Menyimpan…'
                                            : 'Simpan Profil Perusahaan'}
                                    </Button>
                                )}
                            </div>
                        </>
                    ) : (
                        <>
                            <Section
                                title="Logo dan Tampilan"
                                description="Kelola ikon aplikasi, favicon, teks sidebar, dan logo dokumen."
                                icon={PanelsTopLeft}
                            >
                                <div className="grid min-w-0 gap-4 md:grid-cols-2 2xl:grid-cols-3">
                                    <div className="min-w-0 rounded-xl border p-3">
                                        <div className="flex min-w-0 items-center gap-3">
                                            <ImagePreview
                                                src={previewAppIconUrl}
                                                alt="Ikon aplikasi"
                                                className="size-12"
                                            />
                                            <div className="min-w-0 flex-1">
                                                <p className="font-medium break-words">
                                                    Ikon aplikasi
                                                </p>
                                                <label className="mt-1 inline-flex cursor-pointer items-center gap-1 text-sm text-primary has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-60">
                                                    <ImageUp className="size-4" />
                                                    {form.data.app_icon
                                                        ? 'Ganti gambar'
                                                        : 'Pilih gambar'}
                                                    <input
                                                        className="sr-only"
                                                        type="file"
                                                        accept="image/png,image/jpeg,image/webp"
                                                        disabled={
                                                            !canEdit ||
                                                            form.processing
                                                        }
                                                        onChange={(event) => {
                                                            form.setData(
                                                                'reset_app_icon',
                                                                false,
                                                            );
                                                            form.setData(
                                                                'app_icon',
                                                                event.target
                                                                    .files?.[0] ??
                                                                    null,
                                                            );
                                                        }}
                                                    />
                                                </label>
                                            </div>
                                        </div>
                                        <FieldError
                                            message={form.errors.app_icon}
                                        />
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="mt-3"
                                            disabled={
                                                !canEdit || form.processing
                                            }
                                            onClick={() => {
                                                form.setData('app_icon', null);
                                                form.setData(
                                                    'reset_app_icon',
                                                    true,
                                                );
                                            }}
                                        >
                                            Gunakan ikon bawaan
                                        </Button>
                                    </div>
                                    <label className="flex min-w-0 cursor-pointer items-center gap-3 rounded-xl border p-3 has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-60">
                                        <ImagePreview
                                            src={
                                                localDocumentLogoUrl ??
                                                documentLogoUrl
                                            }
                                            alt="Logo versi dokumen"
                                            className="h-12 w-24"
                                        />
                                        <span className="min-w-0 flex-1">
                                            <span className="block font-medium">
                                                Logo versi dokumen
                                            </span>
                                            <span className="mt-1 inline-flex items-center gap-1 text-sm text-primary">
                                                <ImageUp className="size-4" />
                                                {canEdit
                                                    ? 'Pilih gambar'
                                                    : 'Pratinjau'}
                                            </span>
                                            <input
                                                className="sr-only"
                                                type="file"
                                                accept="image/png,image/jpeg,image/webp"
                                                disabled={!canEdit}
                                                onChange={(event) => {
                                                    const file =
                                                        event.target
                                                            .files?.[0] ?? null;
                                                    if (
                                                        file &&
                                                        file.size >
                                                            2 * 1024 * 1024
                                                    ) {
                                                        form.setData(
                                                            'document_logo',
                                                            null,
                                                        );
                                                        form.setError(
                                                            'document_logo',
                                                            'Ukuran logo maksimal 2 MB.',
                                                        );
                                                        event.target.value = '';
                                                        return;
                                                    }
                                                    form.clearErrors(
                                                        'document_logo',
                                                    );
                                                    form.setData(
                                                        'document_logo',
                                                        file,
                                                    );
                                                }}
                                            />
                                            <FieldError
                                                message={
                                                    form.errors.document_logo
                                                }
                                            />
                                        </span>
                                    </label>
                                    <div className="min-w-0 rounded-xl border p-3">
                                        <div className="flex min-w-0 items-center gap-3">
                                            <ImagePreview
                                                src={previewFaviconUrl}
                                                alt="Favicon website"
                                                className="size-12"
                                            />
                                            <div className="min-w-0 flex-1">
                                                <p className="font-medium break-words">
                                                    Favicon website
                                                </p>
                                                <label className="mt-1 inline-flex cursor-pointer items-center gap-1 text-sm text-primary has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-60">
                                                    <ImageUp className="size-4" />
                                                    {form.data.favicon
                                                        ? 'Ganti favicon'
                                                        : 'Pilih favicon'}
                                                    <input
                                                        className="sr-only"
                                                        type="file"
                                                        accept=".png,.ico,image/png,image/vnd.microsoft.icon,image/x-icon"
                                                        disabled={
                                                            !canEdit ||
                                                            form.processing
                                                        }
                                                        onChange={(event) => {
                                                            form.setData(
                                                                'reset_favicon',
                                                                false,
                                                            );
                                                            form.setData(
                                                                'favicon',
                                                                event.target
                                                                    .files?.[0] ??
                                                                    null,
                                                            );
                                                        }}
                                                    />
                                                </label>
                                            </div>
                                        </div>
                                        <FieldError
                                            message={form.errors.favicon}
                                        />
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="mt-3"
                                            disabled={
                                                !canEdit || form.processing
                                            }
                                            onClick={() => {
                                                form.setData('favicon', null);
                                                form.setData(
                                                    'reset_favicon',
                                                    true,
                                                );
                                            }}
                                        >
                                            Gunakan favicon bawaan
                                        </Button>
                                    </div>
                                </div>

                                <div className="mt-6">
                                    {field(
                                        'app_tagline',
                                        'Teks pendamping aplikasi',
                                    )}
                                </div>

                                <div className="mt-6 rounded-xl border border-border bg-muted/20 p-5">
                                    <div className="mb-3 flex items-center gap-2 font-semibold">
                                        <FileImage className="size-4 text-primary" />
                                        Pratinjau branding
                                    </div>
                                    <div className="flex min-w-0 items-center gap-4 rounded-xl border bg-card p-4">
                                        <ImagePreview
                                            src={previewAppIconUrl}
                                            alt="Ikon sidebar"
                                            className="size-10"
                                        />
                                        <div className="min-w-0">
                                            <p className="truncate font-semibold">
                                                {previewSidebarText}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="mt-3 flex min-w-0 items-center gap-3 rounded-xl border bg-card p-3">
                                        <div className="flex min-w-0 items-center gap-2 rounded-md border bg-background px-3 py-2 shadow-sm">
                                            <ImagePreview
                                                src={previewFaviconUrl}
                                                alt="Pratinjau favicon tab browser"
                                                className="size-5 rounded-sm p-0"
                                            />
                                            <span className="max-w-56 truncate text-sm text-muted-foreground">
                                                Trustindo Management System
                                            </span>
                                        </div>
                                        <span className="text-sm text-muted-foreground">
                                            Pratinjau tab browser
                                        </span>
                                    </div>
                                    <div className="mt-3 flex min-w-0 items-center gap-3 rounded-xl border bg-card p-3">
                                        <ImagePreview
                                            src={
                                                localDocumentLogoUrl ??
                                                documentLogoUrl
                                            }
                                            alt="Pratinjau logo dokumen"
                                            className="h-12 w-24"
                                        />
                                        <div className="min-w-0">
                                            <p className="font-medium">
                                                {savedCompanyName ||
                                                    'Nama resmi perusahaan'}
                                            </p>
                                            <p className="truncate text-sm text-muted-foreground">
                                                {savedCompanyShortName ||
                                                    'Nama singkat / merek'}
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </Section>
                            <FieldError message={form.errors.version} />
                            <div className="flex flex-col gap-2 sm:flex-row sm:justify-end">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={!canEdit || form.processing}
                                    onClick={reset}
                                >
                                    Batalkan
                                </Button>
                                {canEdit && (
                                    <Button
                                        type="submit"
                                        disabled={form.processing}
                                    >
                                        {form.processing
                                            ? 'Menyimpan…'
                                            : 'Simpan Tampilan'}
                                    </Button>
                                )}
                            </div>
                            {!canEdit && (
                                <p className="text-right text-sm text-muted-foreground">
                                    Profil hanya dapat diubah oleh Super Admin
                                    dengan izin pengaturan.
                                </p>
                            )}
                        </>
                    )}
                </div>
            </form>
        </>
    );
}
