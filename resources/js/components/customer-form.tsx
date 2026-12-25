import { useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field } from '@/components/workspace';
import InputError from '@/components/input-error';

export type CustomerUserOption = {
    id: number;
    name: string;
};

export type CustomerFormRecord = {
    id: number;
    customer_code: string | null;
    name: string;
    notes: string | null;
    responsible_user: CustomerUserOption | null;
};

type CustomerFormData = {
    customer_code: string;
    name: string;
    responsible_user_id: number | '';
    notes: string;
};

type Props = {
    mode: 'create' | 'edit';
    customer?: CustomerFormRecord;
    responsibleUsers: CustomerUserOption[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

export function CustomerForm({
    mode,
    customer,
    responsibleUsers,
    open,
    onOpenChange,
}: Props) {
    const form = useForm<CustomerFormData>({
        customer_code: customer?.customer_code ?? '',
        name: customer?.name ?? '',
        responsible_user_id: customer?.responsible_user?.id ?? '',
        notes: customer?.notes ?? '',
    });
    const isEditing = mode === 'edit';
    const initialResponsibleUserId = customer?.responsible_user?.id ?? null;
    const hasInitialResponsibleUser = responsibleUsers.some(
        (user) => user.id === initialResponsibleUserId,
    );

    const handleOpenChange = (nextOpen: boolean) => {
        if (form.processing) return;

        if (!nextOpen) {
            form.resetAndClearErrors();
        }

        onOpenChange(nextOpen);
    };

    const submit = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (form.processing) return;

        const selectedResponsibleUserId =
            form.data.responsible_user_id === ''
                ? null
                : Number(form.data.responsible_user_id);
        const responsibleUserChanged =
            selectedResponsibleUserId !== initialResponsibleUserId;

        form.transform((data) => ({
            customer_code: data.customer_code.trim() || null,
            name: data.name,
            ...(isEditing && !responsibleUserChanged
                ? {}
                : { responsible_user_id: selectedResponsibleUserId }),
            notes: data.notes || null,
        }));

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                form.clearErrors();
                onOpenChange(false);
            },
        };

        if (isEditing && customer) {
            form.patch(`/sales/customers/${customer.id}`, options);
            return;
        }

        form.post('/sales/customers', options);
    };

    const fieldClass = 'field w-full';
    const currentResponsibleUser = customer?.responsible_user;

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent className="max-h-[calc(100dvh-2rem)] min-w-0 overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        {isEditing ? 'Edit Customer' : 'Tambah Customer'}
                    </DialogTitle>
                    <DialogDescription>
                        {isEditing
                            ? 'Perbarui informasi Customer. Perubahan akan disimpan ke data perusahaan.'
                            : 'Lengkapi informasi perusahaan pelanggan untuk menambahkannya ke daftar Customer.'}
                    </DialogDescription>
                </DialogHeader>

                <form className="min-w-0 space-y-4" onSubmit={submit}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="min-w-0">
                            <Field label="Kode Customer">
                                <input
                                    id="customer-code"
                                    className={fieldClass}
                                    value={form.data.customer_code}
                                    maxLength={40}
                                    autoComplete="off"
                                    aria-invalid={Boolean(
                                        form.errors.customer_code,
                                    )}
                                    onChange={(event) => {
                                        form.clearErrors('customer_code');
                                        form.setData(
                                            'customer_code',
                                            event.target.value,
                                        );
                                    }}
                                />
                            </Field>
                            <InputError
                                className="mt-1"
                                message={form.errors.customer_code}
                            />
                        </div>

                        <div className="min-w-0">
                            <Field label="Nama Perusahaan *">
                                <input
                                    id="customer-name"
                                    className={fieldClass}
                                    value={form.data.name}
                                    maxLength={200}
                                    required
                                    autoComplete="organization"
                                    aria-invalid={Boolean(form.errors.name)}
                                    onChange={(event) => {
                                        form.clearErrors('name');
                                        form.setData(
                                            'name',
                                            event.target.value,
                                        );
                                    }}
                                />
                            </Field>
                            <InputError
                                className="mt-1"
                                message={form.errors.name}
                            />
                        </div>
                    </div>

                    <div>
                        <Field label="Penanggung Jawab Internal">
                            <select
                                id="customer-responsible-user"
                                className={fieldClass}
                                value={form.data.responsible_user_id}
                                aria-invalid={Boolean(
                                    form.errors.responsible_user_id,
                                )}
                                onChange={(event) => {
                                    form.clearErrors('responsible_user_id');
                                    form.setData(
                                        'responsible_user_id',
                                        event.target.value
                                            ? Number(event.target.value)
                                            : '',
                                    );
                                }}
                            >
                                <option value="">
                                    Tidak ada penanggung jawab
                                </option>
                                {isEditing &&
                                    currentResponsibleUser &&
                                    !hasInitialResponsibleUser && (
                                        <option
                                            value={currentResponsibleUser.id}
                                        >
                                            {currentResponsibleUser.name} — saat
                                            ini
                                        </option>
                                    )}
                                {responsibleUsers.map((user) => (
                                    <option key={user.id} value={user.id}>
                                        {user.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <InputError
                            className="mt-1"
                            message={form.errors.responsible_user_id}
                        />
                        {!responsibleUsers.length && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                Belum ada pengguna aktif yang dapat dipilih.
                            </p>
                        )}
                    </div>

                    <div>
                        <Field label="Catatan">
                            <textarea
                                id="customer-notes"
                                className={`${fieldClass} min-h-28 resize-y py-2`}
                                value={form.data.notes}
                                maxLength={5000}
                                aria-invalid={Boolean(form.errors.notes)}
                                onChange={(event) => {
                                    form.clearErrors('notes');
                                    form.setData('notes', event.target.value);
                                }}
                            />
                        </Field>
                        <InputError
                            className="mt-1"
                            message={form.errors.notes}
                        />
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                            onClick={() => handleOpenChange(false)}
                        >
                            Batal
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing
                                ? 'Menyimpan…'
                                : isEditing
                                  ? 'Simpan Perubahan'
                                  : 'Simpan Customer'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
