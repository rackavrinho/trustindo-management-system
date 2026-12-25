import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import { CustomerForm } from '@/components/customer-form';
import type { CustomerUserOption } from '@/components/customer-form';
import { Button } from '@/components/ui/button';
import { PageTitle } from '@/components/workspace';

type UserSummary = {
    id: number;
    name: string;
};

type Customer = {
    id: number;
    customer_code: string | null;
    name: string;
    notes: string | null;
    responsible_user: UserSummary | null;
    creator: UserSummary | null;
    created_at: string | null;
    updated_at: string | null;
};

type Props = {
    customer: Customer;
    canUpdate: boolean;
    openEdit: boolean;
    responsibleUsers: CustomerUserOption[];
};

function formatDate(value: string | null): string {
    if (!value) return 'Belum tersedia';

    const date = new Date(value);

    return Number.isNaN(date.getTime())
        ? 'Belum tersedia'
        : new Intl.DateTimeFormat('id-ID', {
              day: '2-digit',
              month: 'long',
              year: 'numeric',
              hour: '2-digit',
              minute: '2-digit',
          }).format(date);
}

function DetailItem({ label, value }: { label: string; value: string }) {
    return (
        <div className="min-w-0">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="mt-1 font-medium [overflow-wrap:anywhere]">
                {value}
            </dd>
        </div>
    );
}

export default function CustomerShow({
    customer,
    canUpdate,
    openEdit,
    responsibleUsers,
}: Props) {
    const [isEditOpen, setIsEditOpen] = useState(openEdit);

    return (
        <div className="min-w-0 space-y-6">
            <Head title={customer.name} />
            <Link
                href="/sales/customers"
                prefetch="hover"
                className="inline-flex items-center gap-2 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground"
            >
                <ArrowLeft aria-hidden="true" className="size-4" />
                Kembali ke Customer
            </Link>

            <div className="flex min-w-0 flex-col justify-between gap-3 [overflow-wrap:anywhere] sm:flex-row sm:items-start">
                <PageTitle
                    title={customer.name}
                    description={`Kode Customer: ${
                        customer.customer_code || 'Belum tersedia'
                    }`}
                />
                {canUpdate && (
                    <Button
                        type="button"
                        className="shrink-0"
                        onClick={() => setIsEditOpen(true)}
                    >
                        Edit Customer
                    </Button>
                )}
            </div>

            {canUpdate && (
                <CustomerForm
                    key={`${customer.id}-${customer.updated_at}`}
                    mode="edit"
                    customer={customer}
                    responsibleUsers={responsibleUsers}
                    open={isEditOpen}
                    onOpenChange={setIsEditOpen}
                />
            )}

            <section className="panel min-w-0 p-4 sm:p-6">
                <h2 className="type-section-title mb-5">Informasi Customer</h2>
                <dl className="grid min-w-0 gap-x-8 gap-y-5 sm:grid-cols-2">
                    <DetailItem
                        label="Kode Customer"
                        value={customer.customer_code || 'Belum tersedia'}
                    />
                    <DetailItem
                        label="Nama Perusahaan"
                        value={customer.name || 'Belum tersedia'}
                    />
                    <DetailItem
                        label="Penanggung Jawab Internal"
                        value={
                            customer.responsible_user?.name ??
                            'Belum ditentukan'
                        }
                    />
                    <DetailItem
                        label="Dibuat oleh"
                        value={customer.creator?.name ?? 'Belum tersedia'}
                    />
                    <DetailItem
                        label="Tanggal Dibuat"
                        value={formatDate(customer.created_at)}
                    />
                    <DetailItem
                        label="Terakhir Diperbarui"
                        value={formatDate(customer.updated_at)}
                    />
                </dl>
            </section>

            <section className="panel min-w-0 p-4 sm:p-6">
                <h2 className="type-section-title mb-3">Catatan Customer</h2>
                {customer.notes?.trim() ? (
                    <p className="text-sm leading-6 whitespace-pre-wrap">
                        {customer.notes}
                    </p>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Belum ada catatan untuk Customer ini.
                    </p>
                )}
            </section>
        </div>
    );
}
