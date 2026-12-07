import { Form, Head, usePage } from '@inertiajs/react';
import {
    CheckCircle2,
    CircleUserRound,
    ShieldCheck,
    UserRound,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import ManageTwoFactor from '@/components/manage-two-factor';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Badge } from '@/components/ui/badge';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Auth } from '@/types';

type Props = {
    mustVerifyEmail: boolean;
    status?: string;
    passwordRules: string;
    canManageTwoFactor?: boolean;
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
    twoFactorPending?: boolean;
};

export default function Profile(props: Props) {
    const { auth } = usePage<{ auth: Auth }>().props;
    const [profileEmail, setProfileEmail] = useState(auth.user.email);
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);
    const [activeTab, setActiveTab] = useState<'profile' | 'security'>(
        'profile',
    );
    const previousTab = useRef(activeTab);
    const initials = auth.user.name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0])
        .join('')
        .toUpperCase();
    const emailChanged =
        profileEmail.trim().toLowerCase() !== auth.user.email.toLowerCase();

    const updateTabFromLocation = useCallback(() => {
        const tab =
            window.location.hash === '#security' ? 'security' : 'profile';
        setActiveTab(tab);
        if (
            window.location.hash !== '' &&
            window.location.hash !== '#security' &&
            window.location.hash !== '#profile'
        ) {
            window.history.replaceState(
                window.history.state,
                '',
                `${window.location.pathname}${window.location.search}#profile`,
            );
        }
    }, []);

    useEffect(() => {
        updateTabFromLocation();
        window.addEventListener('hashchange', updateTabFromLocation);
        window.addEventListener('popstate', updateTabFromLocation);

        return () => {
            window.removeEventListener('hashchange', updateTabFromLocation);
            window.removeEventListener('popstate', updateTabFromLocation);
        };
    }, [updateTabFromLocation]);

    useEffect(() => {
        if (previousTab.current === 'security' && activeTab === 'profile') {
            window.dispatchEvent(
                new CustomEvent('trustindo:clear-two-factor-temporary-state'),
            );
        }
        previousTab.current = activeTab;
    }, [activeTab]);

    const selectTab = (tab: 'profile' | 'security') => {
        setActiveTab(tab);
        window.history.pushState(
            window.history.state,
            '',
            `${window.location.pathname}${window.location.search}#${tab}`,
        );
    };

    return (
        <>
            <Head title="Profil Pribadi" />
            <div className="mt-5 mb-7 space-y-2">
                <Heading
                    title="Pengaturan"
                    description="Kelola informasi profil dan keamanan akun Anda dalam satu halaman."
                />
            </div>

            <nav
                className="mb-6 flex w-fit max-w-full rounded-lg border border-border bg-card p-1"
                aria-label="Navigasi profil"
            >
                <a
                    className={`inline-flex items-center gap-2 rounded-md px-5 py-2 text-sm font-medium ring-1 ring-inset focus-visible:outline-2 focus-visible:outline-ring ${activeTab === 'profile' ? 'bg-primary/10 text-primary ring-primary/20 dark:text-primary' : 'text-muted-foreground ring-transparent hover:bg-muted hover:text-foreground'}`}
                    href="#profile"
                    aria-current={activeTab === 'profile' ? 'page' : undefined}
                    onClick={(event) => {
                        event.preventDefault();
                        selectTab('profile');
                    }}
                >
                    <CircleUserRound className="size-4" />
                    Profil
                </a>
                <a
                    className={`inline-flex items-center gap-2 rounded-md px-5 py-2 text-sm font-medium ring-1 ring-inset focus-visible:outline-2 focus-visible:outline-ring ${activeTab === 'security' ? 'bg-primary/10 text-primary ring-primary/20 dark:text-primary' : 'text-muted-foreground ring-transparent hover:bg-muted hover:text-foreground'}`}
                    href="#security"
                    aria-current={activeTab === 'security' ? 'page' : undefined}
                    onClick={(event) => {
                        event.preventDefault();
                        selectTab('security');
                    }}
                >
                    <ShieldCheck className="size-4" />
                    Keamanan
                </a>
            </nav>

            <div className="grid min-w-0 gap-6 lg:grid-cols-[260px_minmax(0,1fr)] xl:gap-7">
                <aside className="min-w-0">
                    <Card className="lg:sticky lg:top-6">
                        <CardContent className="flex flex-col items-center gap-4 pt-6 text-center">
                            <Avatar className="size-24 border border-border">
                                <AvatarFallback className="bg-muted text-2xl font-semibold">
                                    {initials || <UserRound />}
                                </AvatarFallback>
                            </Avatar>
                            <div className="min-w-0 space-y-1">
                                <h2 className="text-lg font-semibold break-words">
                                    {auth.user.name}
                                </h2>
                                <p className="text-sm break-all text-muted-foreground">
                                    {auth.user.email}
                                </p>
                            </div>
                            <div className="flex flex-wrap justify-center gap-2">
                                <Badge className="rounded-full border-primary/20 bg-primary/10 text-primary dark:text-primary">
                                    {auth.roleLabel || 'Tanpa role'}
                                </Badge>
                                <Badge
                                    className={
                                        auth.user.is_active
                                            ? 'rounded-full border-emerald-500/20 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                            : 'rounded-full'
                                    }
                                >
                                    <CheckCircle2 className="size-3.5" />
                                    {auth.user.is_active
                                        ? 'Akun Aktif'
                                        : 'Akun Nonaktif'}
                                </Badge>
                            </div>
                        </CardContent>
                    </Card>
                </aside>

                <div className="min-w-0 space-y-6">
                    {activeTab === 'profile' ? (
                        <>
                            <Card id="profile" className="scroll-mt-6">
                                <CardHeader>
                                    <CardTitle>Informasi Profil</CardTitle>
                                    <CardDescription>
                                        Perbarui informasi pribadi yang
                                        digunakan pada akun Anda.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <Form
                                        {...ProfileController.update.form()}
                                        options={{ preserveScroll: true }}
                                        className="space-y-6"
                                    >
                                        {({ processing, errors }) => (
                                            <>
                                                <div className="grid gap-5 md:grid-cols-2">
                                                    <div className="grid gap-2">
                                                        <Label htmlFor="name">
                                                            Nama lengkap
                                                        </Label>
                                                        <Input
                                                            id="name"
                                                            name="name"
                                                            defaultValue={
                                                                auth.user.name
                                                            }
                                                            required
                                                            maxLength={255}
                                                            autoComplete="name"
                                                        />
                                                        <InputError
                                                            message={
                                                                errors.name
                                                            }
                                                        />
                                                    </div>
                                                    <div className="grid gap-2">
                                                        <Label htmlFor="email">
                                                            Email
                                                        </Label>
                                                        <Input
                                                            id="email"
                                                            name="email"
                                                            type="email"
                                                            defaultValue={
                                                                auth.user.email
                                                            }
                                                            onChange={(event) =>
                                                                setProfileEmail(
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            required
                                                            autoComplete="email"
                                                        />
                                                        <InputError
                                                            message={
                                                                errors.email
                                                            }
                                                        />
                                                    </div>
                                                </div>
                                                {emailChanged && (
                                                    <div className="grid max-w-xl gap-2">
                                                        <Label htmlFor="profile-current-password">
                                                            Kata sandi saat ini
                                                        </Label>
                                                        <PasswordInput
                                                            id="profile-current-password"
                                                            name="current_password"
                                                            autoComplete="current-password"
                                                            required
                                                            showLeadingIcon={
                                                                false
                                                            }
                                                        />
                                                        <p className="text-sm text-muted-foreground">
                                                            Konfirmasi kata
                                                            sandi diperlukan
                                                            untuk mengganti
                                                            alamat email.
                                                        </p>
                                                        <InputError
                                                            message={
                                                                errors.current_password
                                                            }
                                                        />
                                                    </div>
                                                )}
                                                <Button disabled={processing}>
                                                    {processing
                                                        ? 'Menyimpan…'
                                                        : 'Simpan Profil'}
                                                </Button>
                                            </>
                                        )}
                                    </Form>
                                </CardContent>
                            </Card>

                            <Card id="profile-password" className="scroll-mt-6">
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2">
                                        <ShieldCheck className="size-5 text-primary dark:text-primary" />
                                        Ubah Kata Sandi
                                    </CardTitle>
                                    <CardDescription>
                                        Perbarui kata sandi akun Anda untuk
                                        menjaga keamanan.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-6">
                                    <Form
                                        {...SecurityController.update.form()}
                                        options={{ preserveScroll: true }}
                                        resetOnError={[
                                            'password',
                                            'password_confirmation',
                                            'current_password',
                                        ]}
                                        resetOnSuccess
                                        className="space-y-5"
                                    >
                                        {({ errors, processing }) => (
                                            <>
                                                <div className="grid gap-x-5 gap-y-4 md:grid-cols-2 xl:grid-cols-3">
                                                    <div className="grid gap-2">
                                                        <Label htmlFor="current_password">
                                                            Kata sandi saat ini
                                                        </Label>
                                                        <PasswordInput
                                                            id="current_password"
                                                            ref={
                                                                currentPasswordInput
                                                            }
                                                            name="current_password"
                                                            autoComplete="current-password"
                                                        />
                                                        <InputError
                                                            message={
                                                                errors.current_password
                                                            }
                                                        />
                                                    </div>
                                                    <div className="grid gap-2">
                                                        <Label htmlFor="password">
                                                            Kata sandi baru
                                                        </Label>
                                                        <PasswordInput
                                                            id="password"
                                                            ref={passwordInput}
                                                            name="password"
                                                            autoComplete="new-password"
                                                            passwordrules={
                                                                props.passwordRules
                                                            }
                                                        />
                                                        <InputError
                                                            message={
                                                                errors.password
                                                            }
                                                        />
                                                    </div>
                                                    <div className="grid gap-2">
                                                        <Label htmlFor="password_confirmation">
                                                            Konfirmasi kata
                                                            sandi baru
                                                        </Label>
                                                        <PasswordInput
                                                            id="password_confirmation"
                                                            name="password_confirmation"
                                                            autoComplete="new-password"
                                                            passwordrules={
                                                                props.passwordRules
                                                            }
                                                        />
                                                        <InputError
                                                            message={
                                                                errors.password_confirmation
                                                            }
                                                        />
                                                    </div>
                                                </div>
                                                <Button disabled={processing}>
                                                    {processing
                                                        ? 'Memperbarui…'
                                                        : 'Perbarui Kata Sandi'}
                                                </Button>
                                            </>
                                        )}
                                    </Form>
                                </CardContent>
                            </Card>
                        </>
                    ) : (
                        <Card id="security" className="scroll-mt-6">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <ShieldCheck className="size-5 text-primary dark:text-primary" />
                                    Keamanan
                                </CardTitle>
                                <CardDescription>
                                    Kelola autentikasi dua faktor (2FA) dan
                                    perlindungan akun Anda.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <ManageTwoFactor
                                    canManageTwoFactor={
                                        props.canManageTwoFactor
                                    }
                                    requiresConfirmation={
                                        props.requiresConfirmation
                                    }
                                    twoFactorEnabled={props.twoFactorEnabled}
                                    twoFactorPending={props.twoFactorPending}
                                />
                            </CardContent>
                        </Card>
                    )}
                </div>
            </div>
        </>
    );
}
