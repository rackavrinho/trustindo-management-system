import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Errors, Field, PageTitle } from '@/components/workspace';

type Supplier = { id: number; name: string };
type Department = { id: number; name: string; code: string };
type VendorQuotation = {
    id: number;
    supplier_id: number;
    supplier_name_snapshot: string;
    vendor_reference_number: string | null;
    quotation_date: string;
    currency: string;
};
type CustomerPurchaseOrder = {
    id: number;
    external_po_number: string;
    po_date: string;
    customer_name: string;
};
type Item = {
    description: string;
    quantity: string;
    unit: string;
    unit_price: string;
};
function localDate(): string {
    const date = new Date();
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

export default function VendorPurchaseOrderCreate({
    suppliers,
    vendorQuotations,
    customerPurchaseOrders,
    hasSuppliers,
    departmentAssignmentRequired,
    departments,
}: {
    suppliers: Supplier[];
    vendorQuotations: VendorQuotation[];
    customerPurchaseOrders: CustomerPurchaseOrder[];
    hasSuppliers: boolean;
    departmentAssignmentRequired: boolean;
    departments: Department[];
}) {
    const form = useForm({
        department_id: '',
        supplier_id: '',
        vendor_quotation_id: '',
        draft_date: localDate(),
        currency: 'IDR',
        notes: '',
        customer_purchase_order_ids: [] as number[],
        items: [
            { description: '', quantity: '1', unit: 'unit', unit_price: '' },
        ] as Item[],
    });
    const availableQuotations = vendorQuotations.filter(
        (quotation) => String(quotation.supplier_id) === form.data.supplier_id,
    );
    const setItem = (index: number, key: keyof Item, value: string) =>
        form.setData(
            'items',
            form.data.items.map((item, itemIndex) =>
                itemIndex === index ? { ...item, [key]: value } : item,
            ),
        );
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => {
            if (departmentAssignmentRequired) return data;
            const { department_id: _departmentId, ...payload } = data;
            return payload;
        });
        form.post('/purchasing/vendor-purchase-orders');
    };
    return (
        <div className="mx-auto w-full max-w-4xl space-y-6">
            <Head title="Buat Draft Purchase Order" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Buat Draft Purchase Order"
                    description="Catat kebutuhan pembelian sebagai draft internal. Draft ini belum diterbitkan dan bukan PO resmi."
                />
                <Button asChild variant="outline">
                    <Link href="/purchasing/vendor-purchase-orders">
                        <ArrowLeft className="size-4" />
                        Kembali
                    </Link>
                </Button>
            </div>
            {departmentAssignmentRequired && (
                <section className="panel p-5">
                    <Field
                        label="Department Purchasing *"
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
                                Pilih Department Purchasing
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
                    <p className="mt-2 text-sm text-muted-foreground">
                        Department wajib dipilih secara eksplisit untuk dokumen
                        ini.
                    </p>
                </section>
            )}
            {!hasSuppliers ? (
                <section className="panel p-5">
                    <p className="font-medium">Supplier belum tersedia</p>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Tambahkan Supplier & Vendor terlebih dahulu sebelum
                        membuat draft.
                    </p>
                    <Button asChild className="mt-4">
                        <Link href="/purchasing/suppliers/create">
                            Tambah Supplier
                        </Link>
                    </Button>
                </section>
            ) : (
                <form onSubmit={submit} className="panel space-y-6 p-5">
                    <Errors errors={form.errors} />
                    <div className="grid gap-5 sm:grid-cols-2">
                        <Field
                            label="Supplier *"
                            error={form.errors.supplier_id}
                        >
                            <select
                                required
                                className="field w-full"
                                value={form.data.supplier_id}
                                onChange={(event) => {
                                    form.setData((current) => ({
                                        ...current,
                                        supplier_id: event.target.value,
                                        vendor_quotation_id: '',
                                    }));
                                }}
                            >
                                <option value="">Pilih Supplier</option>
                                {suppliers.map((supplier) => (
                                    <option
                                        key={supplier.id}
                                        value={supplier.id}
                                    >
                                        {supplier.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field
                            label="Referensi Quotation Vendor (opsional)"
                            error={form.errors.vendor_quotation_id}
                        >
                            <select
                                className="field w-full"
                                value={form.data.vendor_quotation_id}
                                disabled={
                                    !form.data.supplier_id ||
                                    !availableQuotations.length
                                }
                                onChange={(event) =>
                                    form.setData(
                                        'vendor_quotation_id',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">
                                    Tidak menggunakan referensi
                                </option>
                                {availableQuotations.map((quotation) => (
                                    <option
                                        key={quotation.id}
                                        value={quotation.id}
                                    >
                                        {quotation.vendor_reference_number ||
                                            `Quotation ${quotation.quotation_date}`}{' '}
                                        · {quotation.currency}
                                    </option>
                                ))}
                            </select>
                            <span className="mt-1 block text-xs text-muted-foreground">
                                Referensi tidak menyalin harga atau menyatakan
                                harga disetujui.
                            </span>
                        </Field>
                        <Field
                            label="Tanggal draft *"
                            error={form.errors.draft_date}
                        >
                            <Input
                                type="date"
                                required
                                value={form.data.draft_date}
                                onChange={(event) =>
                                    form.setData(
                                        'draft_date',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field label="Mata uang *" error={form.errors.currency}>
                            <Input
                                required
                                minLength={3}
                                maxLength={3}
                                value={form.data.currency}
                                onChange={(event) =>
                                    form.setData(
                                        'currency',
                                        event.target.value.toUpperCase(),
                                    )
                                }
                            />
                        </Field>
                    </div>
                    {customerPurchaseOrders.length > 0 && (
                        <fieldset className="space-y-2 border-t border-divider pt-5">
                            <legend className="label">
                                Referensi Customer PO Trading (opsional)
                            </legend>
                            <p className="text-xs text-muted-foreground">
                                Pilih referensi secara manual. Customer PO tidak
                                membuat PO Vendor atau menyalin nilai/item.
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
                    <section className="space-y-4 border-t border-divider pt-5">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 className="font-semibold">Rincian item</h2>
                                <p className="text-sm text-muted-foreground">
                                    Subtotal dan total dihitung server saat
                                    draft disimpan.
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    form.setData('items', [
                                        ...form.data.items,
                                        {
                                            description: '',
                                            quantity: '1',
                                            unit: 'unit',
                                            unit_price: '',
                                        },
                                    ])
                                }
                                disabled={form.data.items.length >= 100}
                            >
                                <Plus className="size-4" />
                                Tambah item
                            </Button>
                        </div>
                        {form.data.items.map((item, index) => (
                            <div
                                key={index}
                                className="rounded-lg border border-divider p-4"
                            >
                                <div className="mb-4 flex items-center justify-between">
                                    <h3 className="text-sm font-medium">
                                        Item {index + 1}
                                    </h3>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Hapus item ${index + 1}`}
                                        disabled={form.data.items.length === 1}
                                        onClick={() =>
                                            form.setData(
                                                'items',
                                                form.data.items.filter(
                                                    (_, itemIndex) =>
                                                        itemIndex !== index,
                                                ),
                                            )
                                        }
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                </div>
                                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                                    <Field
                                        label="Deskripsi *"
                                        error={
                                            form.errors[
                                                `items.${index}.description`
                                            ]
                                        }
                                    >
                                        <Input
                                            required
                                            maxLength={255}
                                            value={item.description}
                                            onChange={(event) =>
                                                setItem(
                                                    index,
                                                    'description',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Kuantitas *"
                                        error={
                                            form.errors[
                                                `items.${index}.quantity`
                                            ]
                                        }
                                    >
                                        <Input
                                            type="number"
                                            required
                                            min="0.001"
                                            step="0.001"
                                            value={item.quantity}
                                            onChange={(event) =>
                                                setItem(
                                                    index,
                                                    'quantity',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Satuan *"
                                        error={
                                            form.errors[`items.${index}.unit`]
                                        }
                                    >
                                        <Input
                                            required
                                            maxLength={30}
                                            value={item.unit}
                                            onChange={(event) =>
                                                setItem(
                                                    index,
                                                    'unit',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Harga satuan *"
                                        error={
                                            form.errors[
                                                `items.${index}.unit_price`
                                            ]
                                        }
                                    >
                                        <Input
                                            type="number"
                                            required
                                            min="0.01"
                                            step="0.01"
                                            value={item.unit_price}
                                            onChange={(event) =>
                                                setItem(
                                                    index,
                                                    'unit_price',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                </div>
                            </div>
                        ))}
                    </section>
                    <Field label="Catatan" error={form.errors.notes}>
                        <textarea
                            className="field min-h-24 w-full"
                            maxLength={5000}
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData('notes', event.target.value)
                            }
                        />
                    </Field>
                    <div className="flex justify-end">
                        <Button type="submit" disabled={form.processing}>
                            Simpan Draft PO
                        </Button>
                    </div>
                </form>
            )}
        </div>
    );
}
