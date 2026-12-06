import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Errors, Field, PageTitle } from '@/components/workspace';

type PurchaseOrderItem = {
    id: number;
    description: string;
    quantity: string;
    unit: string;
    recorded_quantity: string;
    remaining_quantity: string;
};
type PurchaseOrder = {
    id: number;
    purchase_order_uuid: string;
    supplier_name_snapshot: string;
    draft_date: string;
    status: string;
    items: PurchaseOrderItem[];
};
type Department = { id: number; name: string; code: string };
type ReceiptItemInput = {
    vendor_purchase_order_item_id: string;
    quantity: string;
};
function localDate(): string {
    const date = new Date();
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

export default function GoodsReceiptCreate({
    purchaseOrders,
    hasPurchaseOrders,
    departmentAssignmentRequired,
    selectedDepartmentId,
    departments,
}: {
    purchaseOrders: PurchaseOrder[];
    hasPurchaseOrders: boolean;
    departmentAssignmentRequired: boolean;
    selectedDepartmentId: number | null;
    departments: Department[];
}) {
    const form = useForm({
        department_id: selectedDepartmentId ? String(selectedDepartmentId) : '',
        vendor_purchase_order_id: '',
        recorded_date: localDate(),
        source_reference: '',
        notes: '',
        items: [] as ReceiptItemInput[],
    });
    const selectedOrder = purchaseOrders.find(
        (order) => String(order.id) === form.data.vendor_purchase_order_id,
    );
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => {
            if (departmentAssignmentRequired) return data;
            const { department_id: _departmentId, ...payload } = data;
            return payload;
        });
        form.post('/purchasing/goods-receipts');
    };
    const toggleItem = (item: PurchaseOrderItem, checked: boolean) => {
        form.setData(
            'items',
            checked
                ? [
                      ...form.data.items,
                      {
                          vendor_purchase_order_item_id: String(item.id),
                          quantity: '',
                      },
                  ]
                : form.data.items.filter(
                      (selected) =>
                          selected.vendor_purchase_order_item_id !==
                          String(item.id),
                  ),
        );
    };
    const setQuantity = (id: string, quantity: string) =>
        form.setData(
            'items',
            form.data.items.map((item) =>
                item.vendor_purchase_order_item_id === id
                    ? { ...item, quantity }
                    : item,
            ),
        );

    return (
        <div className="mx-auto w-full max-w-4xl space-y-6">
            <Head title="Catat Draft Goods Receipt" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Catat Draft Goods Receipt"
                    description="Pencatatan sementara dari Vendor PO released; tidak mengubah stok atau status PO dan belum diverifikasi."
                />
                <Button asChild variant="outline">
                    <Link href="/purchasing/goods-receipts">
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
                            onChange={(event) => {
                                const departmentId = event.target.value;
                                form.setData((current) => ({
                                    ...current,
                                    department_id: departmentId,
                                    vendor_purchase_order_id: '',
                                    items: [],
                                }));
                                router.get(
                                    '/purchasing/goods-receipts/create',
                                    {
                                        department_id:
                                            departmentId || undefined,
                                    },
                                    {
                                        preserveState: true,
                                        preserveScroll: true,
                                        replace: true,
                                    },
                                );
                            }}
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
                        Pilih Department secara eksplisit. PO yang ditampilkan
                        harus berada pada Department yang sama.
                    </p>
                </section>
            )}
            {!hasPurchaseOrders ? (
                <section className="panel p-5">
                    <p className="font-medium">
                        {departmentAssignmentRequired && !selectedDepartmentId
                            ? 'Pilih Department Purchasing terlebih dahulu'
                            : 'Tidak ada Vendor PO released yang dapat dipilih'}
                    </p>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Pilihannya hanya mencakup Vendor PO released yang dapat
                        Anda lihat. Goods Receipt lama tetap tersedia pada
                        daftar dan detailnya.
                    </p>
                </section>
            ) : (
                <form onSubmit={submit} className="panel space-y-6 p-5">
                    <div className="rounded-lg border border-amber-500/40 bg-amber-500/5 p-4 text-sm">
                        <p className="font-semibold">
                            Catatan sementara, belum diverifikasi
                        </p>
                        <p className="mt-1 text-muted-foreground">
                            PO sudah released, tetapi catatan ini tetap draft
                            sementara dan bukan bukti barang telah diterima
                            secara resmi.
                        </p>
                    </div>
                    <Errors errors={form.errors} />
                    <div className="grid gap-5 sm:grid-cols-2">
                        <Field
                            label="Vendor Purchase Order Released *"
                            error={form.errors.vendor_purchase_order_id}
                        >
                            <select
                                required
                                className="field w-full"
                                value={form.data.vendor_purchase_order_id}
                                onChange={(event) => {
                                    form.setData((current) => ({
                                        ...current,
                                        vendor_purchase_order_id:
                                            event.target.value,
                                        items: [],
                                    }));
                                }}
                            >
                                <option value="">
                                    Pilih Vendor PO released
                                </option>
                                {purchaseOrders.map((order) => (
                                    <option key={order.id} value={order.id}>
                                        {order.purchase_order_uuid} ·{' '}
                                        {order.supplier_name_snapshot}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field
                            label="Tanggal pencatatan *"
                            error={form.errors.recorded_date}
                        >
                            <Input
                                type="date"
                                required
                                value={form.data.recorded_date}
                                onChange={(event) =>
                                    form.setData(
                                        'recorded_date',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="Referensi sumber (opsional)"
                            error={form.errors.source_reference}
                        >
                            <Input
                                maxLength={200}
                                placeholder="Contoh: referensi dokumen sumber"
                                value={form.data.source_reference}
                                onChange={(event) =>
                                    form.setData(
                                        'source_reference',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                    </div>
                    {selectedOrder && (
                        <section className="space-y-4 border-t border-divider pt-5">
                            <div>
                                <h2 className="font-semibold">
                                    Item PO yang dicatat
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Pilih item dan masukkan kuantitas catatan
                                    sementara. Total semua draft Goods Receipt
                                    untuk item yang sama tidak boleh melebihi
                                    kuantitas PO; catatan ini belum
                                    diverifikasi.
                                </p>
                            </div>
                            {selectedOrder.items.length ? (
                                selectedOrder.items.map((item) => {
                                    const selected = form.data.items.find(
                                        (row) =>
                                            row.vendor_purchase_order_item_id ===
                                            String(item.id),
                                    );
                                    const selectedIndex =
                                        form.data.items.findIndex(
                                            (row) =>
                                                row.vendor_purchase_order_item_id ===
                                                String(item.id),
                                        );
                                    return (
                                        <div
                                            key={item.id}
                                            className="grid gap-4 rounded-lg border border-divider p-4 sm:grid-cols-[minmax(0,1fr)_220px] sm:items-center"
                                        >
                                            <label className="flex min-w-0 items-start gap-3">
                                                <input
                                                    className="mt-1 size-4 accent-primary"
                                                    type="checkbox"
                                                    disabled={
                                                        Number(
                                                            item.remaining_quantity,
                                                        ) <= 0
                                                    }
                                                    checked={Boolean(selected)}
                                                    onChange={(event) =>
                                                        toggleItem(
                                                            item,
                                                            event.target
                                                                .checked,
                                                        )
                                                    }
                                                />
                                                <span className="min-w-0">
                                                    <span className="block font-medium">
                                                        {item.description}
                                                    </span>
                                                    <span className="mt-1 block text-sm text-muted-foreground">
                                                        Kuantitas pesanan:{' '}
                                                        {item.quantity}{' '}
                                                        {item.unit}. Sudah
                                                        dicatat:{' '}
                                                        {item.recorded_quantity}
                                                        ; tersisa:{' '}
                                                        {
                                                            item.remaining_quantity
                                                        }{' '}
                                                        {item.unit}.
                                                    </span>
                                                </span>
                                            </label>
                                            {selected && (
                                                <Field
                                                    label={`Kuantitas catatan sementara (${item.unit}) *`}
                                                    error={
                                                        form.errors[
                                                            `items.${selectedIndex}.quantity`
                                                        ]
                                                    }
                                                >
                                                    <Input
                                                        type="number"
                                                        min="0.001"
                                                        max={
                                                            item.remaining_quantity
                                                        }
                                                        step="0.001"
                                                        required
                                                        value={
                                                            selected.quantity
                                                        }
                                                        onChange={(event) =>
                                                            setQuantity(
                                                                String(item.id),
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                </Field>
                                            )}
                                        </div>
                                    );
                                })
                            ) : (
                                <p className="rounded-lg border border-divider p-4 text-sm text-muted-foreground">
                                    PO ini tidak memiliki rincian item yang
                                    dapat dicatat.
                                </p>
                            )}
                            {form.errors.items && (
                                <p
                                    className="text-sm text-destructive"
                                    role="alert"
                                >
                                    {form.errors.items}
                                </p>
                            )}
                        </section>
                    )}
                    <Field label="Catatan (opsional)" error={form.errors.notes}>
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
                        <Button
                            type="submit"
                            disabled={form.processing || !selectedOrder}
                        >
                            Simpan Draft Sementara
                        </Button>
                    </div>
                </form>
            )}
        </div>
    );
}
