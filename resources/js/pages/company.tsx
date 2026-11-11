import { Head, useForm } from '@inertiajs/react';
import {
    Building2,
    ChevronDown,
    FileImage,
    ImageUp,
    PanelsTopLeft,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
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
    version: number;
};

type TextField = keyof Omit<ProfileForm, 'document_logo' | 'version'>;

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
    open,
    onOpenChange,
    children,
}: {
    title: string;
    description: string;
    icon: typeof Building2;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    children: React.ReactNode;
}) {
    return (
        <Collapsible
            open={open}
            onOpenChange={onOpenChange}
            className="overflow-hidden rounded-2xl border bg-card text-card-foreground shadow-sm"
        >
            <CollapsibleTrigger className="flex w-full items-center gap-4 px-5 py-4 text-left transition-colors outline-none hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset">
                <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                    <Icon className="size-5" aria-hidden="true" />
                </span>
                <span className="min-w-0 flex-1">
                    <span className="block font-semibold">{title}</span>
                    <span className="mt-1 block text-sm text-muted-foreground">
                        {description}
                    </span>
                </span>
                <ChevronDown
                    className={`size-5 shrink-0 transition-transform ${open ? 'rotate-180' : ''}`}
                    aria-hidden="true"
                />
            </CollapsibleTrigger>
            <CollapsibleContent className="border-t px-5 py-5">
                {children}
            </CollapsibleContent>
        </Collapsible>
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
    applicationName,
    mainLogoUrl,
    faviconUrl,
    documentLogoUrl,
    canEdit,
}: {
    profile: Profile;
    applicationName: string;
    mainLogoUrl: string;
    faviconUrl: string;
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
        version: profile.version,
    });
    const [identityOpen, setIdentityOpen] = useState(true);
    const [brandingOpen, setBrandingOpen] = useState(true);
    const [localDocumentLogoUrl, setLocalDocumentLogoUrl] = useState<
        string | null
    >(null);

    useEffect(() => {
        if (!form.data.document_logo) {
            setLocalDocumentLogoUrl(null);
            return;
        }

        const url = URL.createObjectURL(form.data.document_logo);
        setLocalDocumentLogoUrl(url);
        return () => URL.revokeObjectURL(url);
    }, [form.data.document_logo]);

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
        form.reset();
        form.clearErrors();
        setLocalDocumentLogoUrl(null);
    };

    return (
        <>
            <Head title="Profil Perusahaan" />
            <PageTitle
                title="Profil Perusahaan"
                description="Identitas dan tampilan perusahaan"
            />

            <form
                className="space-y-4 pb-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.transform((data) => ({ ...data, _method: 'PUT' }));
                    form.post('/perusahaan/profil', {
                        forceFormData: true,
                        preserveScroll: true,
                        onSuccess: () => {
                            const saved = {
                                ...form.data,
                                document_logo: null,
                                version: form.data.version + 1,
                            };
                            form.setDefaults(saved);
                            form.setData('version', saved.version);
                            form.setData('document_logo', null);
                        },
                    });
                }}
            >
                <Section
                    title="Identitas Perusahaan"
                    description="Nama, alamat, dan kontak perusahaan"
                    icon={Building2}
                    open={identityOpen}
                    onOpenChange={setIdentityOpen}
                >
                    <div className="grid gap-x-4 gap-y-5 md:grid-cols-2">
                        {field('name', 'Nama resmi perusahaan')}
                        {field('short_name', 'Nama singkat / merek')}
                        <div className="md:col-span-2">
                            {field('address', 'Alamat kantor', {
                                multiline: true,
                            })}
                        </div>
                        {field('phone', 'Nomor telepon', {
                            placeholder: 'Contoh: +62 812-3456-7890',
                        })}
                        {field('whatsapp', 'Nomor WhatsApp perusahaan', {
                            placeholder: 'Contoh: +62 812-3456-7890',
                        })}
                        <div className="md:col-span-2">
                            {field('email', 'Email perusahaan', {
                                type: 'email',
                            })}
                        </div>
                    </div>
                    <details className="mt-6 rounded-xl border p-4">
                        <summary className="cursor-pointer font-medium">
                            Informasi legal dan digital lainnya
                        </summary>
                        <div className="mt-4 grid gap-4 md:grid-cols-2">
                            {legalFields.map(({ key, label }) =>
                                field(key, label, {
                                    type:
                                        key === 'website' || key === 'logo_url'
                                            ? 'url'
                                            : 'text',
                                }),
                            )}
                        </div>
                    </details>
                </Section>

                <Section
                    title="Logo dan Tampilan"
                    description="Logo, favicon, nama aplikasi, dan pratinjau"
                    icon={PanelsTopLeft}
                    open={brandingOpen}
                    onOpenChange={setBrandingOpen}
                >
                    <div className="grid gap-3 lg:grid-cols-3">
                        <div className="flex min-w-0 items-center gap-3 rounded-xl border p-3">
                            <ImagePreview
                                src={mainLogoUrl}
                                alt="Logo utama perusahaan"
                                className="h-12 w-24"
                            />
                            <div className="min-w-0">
                                <p className="font-medium">
                                    Logo utama perusahaan
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    Aset branding yang sedang digunakan
                                </p>
                            </div>
                        </div>
                        <label className="flex min-w-0 cursor-pointer items-center gap-3 rounded-xl border p-3 has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-60">
                            <ImagePreview
                                src={localDocumentLogoUrl ?? documentLogoUrl}
                                alt="Logo versi dokumen"
                                className="h-12 w-24"
                            />
                            <span className="min-w-0 flex-1">
                                <span className="block font-medium">
                                    Logo versi dokumen
                                </span>
                                <span className="mt-1 inline-flex items-center gap-1 text-sm text-primary">
                                    <ImageUp className="size-4" />
                                    {canEdit ? 'Pilih gambar' : 'Pratinjau'}
                                </span>
                                <input
                                    className="sr-only"
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp"
                                    disabled={!canEdit}
                                    onChange={(event) =>
                                        form.setData(
                                            'document_logo',
                                            event.target.files?.[0] ?? null,
                                        )
                                    }
                                />
                                <FieldError
                                    message={form.errors.document_logo}
                                />
                            </span>
                        </label>
                        <div className="flex min-w-0 items-center gap-3 rounded-xl border p-3">
                            <ImagePreview
                                src={faviconUrl}
                                alt="Favicon website"
                            />
                            <div className="min-w-0">
                                <p className="font-medium">Favicon website</p>
                                <p className="text-sm text-muted-foreground">
                                    Favicon yang sedang digunakan
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="mt-5 grid gap-4 md:grid-cols-2">
                        <Field label="Nama aplikasi">
                            <input
                                className="field"
                                value={applicationName}
                                readOnly
                                aria-readonly="true"
                            />
                            <p className="mt-1 text-xs text-muted-foreground">
                                Dikelola oleh konfigurasi aplikasi dan tidak
                                diubah dari halaman ini.
                            </p>
                        </Field>
                        {field('app_tagline', 'Teks pendamping')}
                    </div>

                    <div className="mt-5 rounded-xl border bg-muted/30 p-4">
                        <div className="mb-3 flex items-center gap-2 font-semibold">
                            <FileImage className="size-4 text-primary" />
                            Pratinjau branding
                        </div>
                        <div className="flex min-w-0 items-center gap-4 rounded-xl border bg-card p-4">
                            <ImagePreview
                                src={mainLogoUrl}
                                alt="Pratinjau logo aplikasi"
                                className="h-14 w-28"
                            />
                            <div className="min-w-0">
                                <p className="truncate font-semibold">
                                    {applicationName}
                                </p>
                                <p className="truncate text-sm text-muted-foreground">
                                    {form.data.app_tagline ||
                                        'Teks pendamping aplikasi'}
                                </p>
                            </div>
                        </div>
                        <div className="mt-3 flex min-w-0 items-center gap-3 rounded-xl border bg-card p-3">
                            <ImagePreview
                                src={localDocumentLogoUrl ?? documentLogoUrl}
                                alt="Pratinjau logo dokumen"
                                className="h-12 w-24"
                            />
                            <div className="min-w-0">
                                <p className="font-medium">
                                    {form.data.name || 'Nama resmi perusahaan'}
                                </p>
                                <p className="truncate text-sm text-muted-foreground">
                                    {form.data.short_name ||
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
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? 'Menyimpan…' : 'Simpan'}
                        </Button>
                    )}
                </div>
                {!canEdit && (
                    <p className="text-right text-sm text-muted-foreground">
                        Profil hanya dapat diubah oleh Super Admin dengan izin
                        pengaturan.
                    </p>
                )}
            </form>
        </>
    );
}
