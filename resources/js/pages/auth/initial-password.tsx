import { Head, useForm } from '@inertiajs/react';
import { Eye, EyeOff } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import InputError from '@/components/input-error';
import { Field } from '@/components/workspace';

export default function InitialPassword() {
    const [showCurrent, setShowCurrent] = useState(false);
    const [showNew, setShowNew] = useState(false);
    const [showConfirmation, setShowConfirmation] = useState(false);
    const form = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });
    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.put('/account/initial-password', {
            onSuccess: () => form.reset(),
        });
    };

    return (
        <main className="mx-auto w-full max-w-2xl">
            <div className="w-full space-y-5">
                <Head title="Ganti Password Awal" />
                <div className="mb-6">
                    <h1 className="text-4xl font-bold tracking-tight">
                        Ganti Password Awal
                    </h1>
                    <p className="mt-3 text-base leading-7 text-muted-foreground sm:text-lg">
                        Untuk melindungi akun, buat password baru sebelum
                        membuka modul kerja.
                    </p>
                </div>
                <form
                    className="panel space-y-5 p-6 [&_.field]:min-h-12 [&_.field]:text-base [&_.label]:mb-3 [&_.label]:text-base"
                    onSubmit={submit}
                >
                    <div>
                        <Field label="Password awal saat ini *">
                            <div className="flex gap-2">
                                <input
                                    type={showCurrent ? 'text' : 'password'}
                                    autoComplete="current-password"
                                    required
                                    className="field min-w-0 flex-1"
                                    value={form.data.current_password}
                                    onChange={(event) =>
                                        form.setData(
                                            'current_password',
                                            event.target.value,
                                        )
                                    }
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label={
                                        showCurrent
                                            ? 'Sembunyikan password'
                                            : 'Tampilkan password'
                                    }
                                    onClick={() =>
                                        setShowCurrent((value) => !value)
                                    }
                                >
                                    {showCurrent ? (
                                        <EyeOff className="size-4" />
                                    ) : (
                                        <Eye className="size-4" />
                                    )}
                                </Button>
                            </div>
                        </Field>
                        <InputError
                            className="mt-1"
                            message={form.errors.current_password}
                        />
                    </div>
                    <div>
                        <Field label="Password baru *">
                            <div className="flex gap-2">
                                <input
                                    type={showNew ? 'text' : 'password'}
                                    autoComplete="new-password"
                                    required
                                    className="field min-w-0 flex-1"
                                    value={form.data.password}
                                    onChange={(event) =>
                                        form.setData(
                                            'password',
                                            event.target.value,
                                        )
                                    }
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label={
                                        showNew
                                            ? 'Sembunyikan password baru'
                                            : 'Tampilkan password baru'
                                    }
                                    onClick={() =>
                                        setShowNew((value) => !value)
                                    }
                                >
                                    {showNew ? (
                                        <EyeOff className="size-4" />
                                    ) : (
                                        <Eye className="size-4" />
                                    )}
                                </Button>
                            </div>
                        </Field>
                        <InputError
                            className="mt-1"
                            message={form.errors.password}
                        />
                    </div>
                    <div>
                        <Field label="Konfirmasi password baru *">
                            <div className="flex gap-2">
                                <input
                                    type={
                                        showConfirmation ? 'text' : 'password'
                                    }
                                    autoComplete="new-password"
                                    required
                                    className="field min-w-0 flex-1"
                                    value={form.data.password_confirmation}
                                    onChange={(event) =>
                                        form.setData(
                                            'password_confirmation',
                                            event.target.value,
                                        )
                                    }
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label={
                                        showConfirmation
                                            ? 'Sembunyikan konfirmasi password'
                                            : 'Tampilkan konfirmasi password'
                                    }
                                    onClick={() =>
                                        setShowConfirmation((value) => !value)
                                    }
                                >
                                    {showConfirmation ? (
                                        <EyeOff className="size-4" />
                                    ) : (
                                        <Eye className="size-4" />
                                    )}
                                </Button>
                            </div>
                        </Field>
                        <InputError
                            className="mt-1"
                            message={form.errors.password_confirmation}
                        />
                    </div>
                    <p className="text-xs text-muted-foreground">
                        Sesi aktif lain akan dicabut setelah password diganti.
                    </p>
                    <Button
                        className="h-14 w-full text-lg"
                        disabled={form.processing}
                    >
                        {form.processing
                            ? 'Menyimpan…'
                            : 'Ganti password dan lanjutkan'}
                    </Button>
                </form>
            </div>
        </main>
    );
}
