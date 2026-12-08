import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Errors, Field, PageTitle } from '@/components/workspace';

type Item = {
    description: string;
    quantity: string;
    unit: string;
    estimated_unit_price: string;
};
type CustomerPurchaseOrder = {
    id: number;
    external_po_number: string;
    po_date: string;
    customer_name: string;
};
type Department = { id: number; name: string; code: string };
type FormData = {
    department_id: string;
    description: string;
    items: Item[];
    customer_purchase_order_ids: number[];
};
const newItem = (): Item => ({
    description: '',
    quantity: '1',
    unit: '',
    estimated_unit_price: '0.00',
});

export default function PurchaseRequestCreate({
    customerPurchaseOrders,
    departmentAssignmentRequired,
    departments,
}: {
    customerPurchaseOrders: CustomerPurchaseOrder[];
    departmentAssignmentRequired: boolean;
    departments: Department[];
}) {
    const form = useForm<FormData>({
        department_id: '',
        description: '',
        items: [newItem()],
        customer_purchase_order_ids: [],
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => {
            if (departmentAssignmentRequired) return data;
            const { department_id: _departmentId, ...payload } = data;
            return payload;
        });
        form.post('/accounting/purchase-requests', { preserveScroll: true });
    };
    const updateItem = (index: number, field: keyof Item, value: string) =>
        form.setData(
            'items',
            form.data.items.map((item, row) =>
                row === index ? { ...item, [field]: value } : item,
            ),
        );
    const itemError = (index: number, field: keyof Item): string | undefined =>
        (form.errors as Record<string, string | undefined>)[
            `items.${index}.${field}`
        ];

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Buat Purchase Request" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Buat Purchase Request"
                    description="Simpan kebutuhan dan estimasi sebagai draft. Total dihitung oleh server; draft ini belum diajukan untuk approval."
                />
                <Button asChild variant="outline">
                    <Link href="/accounting/purchase-requests">Daftar</Link>
                </Button>
            </div>
            <form onSubmit={submit} className="panel max-w-5xl space-y-5 p-5">
                <Errors errors={form.errors} />
                {departmentAssignmentRequired && (
                    <Field
                        label="Department Accounting *"
                        error={form.errors.department_id}
                    >
                        <select
                            required
                            className="field w-full"
                            value={form.data.department_id}
                            onChange={(event) =>
                                form.setData(
                                    'department_id',
                                    event.target.value,
                                )
                            }
                        >
                            <option value="">
                                Pilih Department Accounting
                            </option>
                            {departments.map((department) => (
                                <option
                                    key={department.id}
                                    value={department.id}
                                >
                                    {department.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                )}
                <Field
                    label="Deskripsi kebutuhan"
                    error={form.errors.description}
                >
                    <textarea
                        required
                        maxLength={5000}
                        rows={3}
                        className="field w-full"
                        value={form.data.description}
                        onChange={(event) =>
                            form.setData('description', event.target.value)
                        }
                    />
                </Field>
                {customerPurchaseOrders.length > 0 && (
                    <fieldset className="space-y-2">
                        <legend className="label">
                            Referensi Customer PO Trading (opsional)
                        </legend>
                        <p className="text-xs text-muted-foreground">
                            Pilih referensi secara manual. Dokumen dan nilai
                            Purchase Request tidak dibuat dari Customer PO.
                        </p>
                        <div className="grid gap-2 sm:grid-cols-2">
                            {customerPurchaseOrders.map((purchaseOrder) => (
                                <label
                                    key={purchaseOrder.id}
                                    className="flex items-start gap-2 rounded-lg border border-divider p-3 text-sm"
                                >
                                    <input
                                        type="checkbox"
                                        checked={form.data.customer_purchase_order_ids.includes(
                                            purchaseOrder.id,
                                        )}
                                        onChange={(event) =>
                                            form.setData(
                                                'customer_purchase_order_ids',
                                                event.target.checked
                                                    ? [
                                                          ...form.data
                                                              .customer_purchase_order_ids,
                                                          purchaseOrder.id,
                                                      ]
                                                    : form.data.customer_purchase_order_ids.filter(
                                                          (id) =>
                                                              id !==
                                                              purchaseOrder.id,
                                                      ),
                                            )
                                        }
                                    />
                                    <span>
                                        {purchaseOrder.external_po_number} ·{' '}
                                        {purchaseOrder.customer_name} ·{' '}
                                        {purchaseOrder.po_date}
                                    </span>
                                </label>
                            ))}
                        </div>
                        {form.errors.customer_purchase_order_ids && (
                            <p
                                className="text-sm text-destructive"
                                role="alert"
                            >
                                {form.errors.customer_purchase_order_ids}
                            </p>
                        )}
                    </fieldset>
                )}
                <fieldset className="space-y-4">
                    <legend className="label mb-3">Item kebutuhan</legend>
                    {form.data.items.map((item, index) => (
                        <div
                            key={index}
                            className="rounded-lg border border-divider p-4"
                        >
                            <div className="mb-3 flex items-center justify-between">
                                <h2 className="font-semibold">
                                    Item {index + 1}
                                </h2>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    aria-label={`Hapus item ${index + 1}`}
                                    disabled={form.data.items.length === 1}
                                    onClick={() =>
                                        form.setData(
                                            'items',
                                            form.data.items.filter(
                                                (_, row) => row !== index,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 className="size-4" />
                                    Hapus
                                </Button>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                                <Field
                                    label="Nama / spesifikasi"
                                    error={itemError(index, 'description')}
                                >
                                    <input
                                        required
                                        maxLength={255}
                                        className="field w-full"
                                        value={item.description}
                                        onChange={(event) =>
                                            updateItem(
                                                index,
                                                'description',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Kuantitas"
                                    error={itemError(index, 'quantity')}
                                >
                                    <input
                                        required
                                        inputMode="decimal"
                                        pattern="(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,3})?"
                                        className="field w-full"
                                        value={item.quantity}
                                        onChange={(event) =>
                                            updateItem(
                                                index,
                                                'quantity',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Satuan"
                                    error={itemError(index, 'unit')}
                                >
                                    <input
                                        required
                                        maxLength={30}
                                        className="field w-full"
                                        value={item.unit}
                                        onChange={(event) =>
                                            updateItem(
                                                index,
                                                'unit',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Estimasi harga satuan"
                                    error={itemError(
                                        index,
                                        'estimated_unit_price',
                                    )}
                                >
                                    <input
                                        required
                                        inputMode="decimal"
                                        pattern="(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,2})?"
                                        className="field w-full"
                                        value={item.estimated_unit_price}
                                        onChange={(event) =>
                                            updateItem(
                                                index,
                                                'estimated_unit_price',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            </div>
                        </div>
                    ))}
                    {form.errors.items && (
                        <p className="text-sm text-destructive" role="alert">
                            {form.errors.items}
                        </p>
                    )}
                </fieldset>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() =>
                        form.setData('items', [...form.data.items, newItem()])
                    }
                    disabled={form.data.items.length >= 100}
                >
                    <Plus className="size-4" />
                    Tambah item
                </Button>
                <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                    Estimasi per baris dihitung dari kuantitas × harga satuan,
                    dibulatkan ke dua desimal. Belum ada mata uang, approval,
                    atau status pengajuan yang ditetapkan.
                </p>
                <div className="flex justify-end">
                    <Button disabled={form.processing}>
                        {form.processing ? 'Menyimpan…' : 'Simpan Draft'}
                    </Button>
                </div>
            </form>
        </div>
    );
}
