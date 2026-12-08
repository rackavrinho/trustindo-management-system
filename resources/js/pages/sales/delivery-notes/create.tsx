import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Errors, Field, PageTitle } from '@/components/workspace';
type PurchaseOrder = {
    id: number;
    external_po_number: string;
    customer_id: number;
    customer: string;
    currency: string;
    order_amount: string;
};
type Item = { description: string; quantity: string; unit: string };
type Props = { purchaseOrders: PurchaseOrder[]; today: string };
export default function DeliveryNoteCreate({ purchaseOrders, today }: Props) {
    const form = useForm({
        customer_purchase_order_id: '',
        customer_id: '',
        delivery_date: today,
        origin_address: '',
        destination_address: '',
        vehicle_details: '',
        driver_name: '',
        recipient_name: '',
        notes: '',
        items: [{ description: '', quantity: '1', unit: 'pcs' }] as Item[],
    });
    const selected = purchaseOrders.find(
        (po) => String(po.id) === form.data.customer_purchase_order_id,
    );
    const setItem = (i: number, key: keyof Item, value: string) =>
        form.setData(
            'items',
            form.data.items.map((item, index) =>
                index === i ? { ...item, [key]: value } : item,
            ),
        );
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/sales/delivery-notes', { preserveScroll: true });
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Catat Surat Jalan" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Catat Surat Jalan"
                    description="Pilih PO dalam scope Anda dan catat pengiriman barang."
                />
                <Button asChild variant="outline">
                    <Link href="/sales/delivery-notes">Daftar</Link>
                </Button>
            </div>
            <form onSubmit={submit} className="panel space-y-5 p-5">
                <Errors errors={form.errors} />
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        label="PO Customer"
                        error={form.errors.customer_purchase_order_id}
                    >
                        <select
                            required
                            className="field w-full"
                            value={form.data.customer_purchase_order_id}
                            onChange={(event) => {
                                const po = purchaseOrders.find(
                                    (item) =>
                                        String(item.id) === event.target.value,
                                );
                                form.setData({
                                    ...form.data,
                                    customer_purchase_order_id:
                                        event.target.value,
                                    customer_id: po
                                        ? String(po.customer_id)
                                        : '',
                                });
                            }}
                        >
                            <option value="">Pilih PO</option>
                            {purchaseOrders.map((po) => (
                                <option key={po.id} value={po.id}>
                                    {po.external_po_number} · {po.customer}
                                </option>
                            ))}
                        </select>
                        {purchaseOrders.length === 0 && (
                            <span className="text-xs text-muted-foreground">
                                Tidak ada PO yang dapat Anda akses.
                            </span>
                        )}
                    </Field>
                    <Field label="Customer" error={form.errors.customer_id}>
                        <input
                            readOnly
                            className="field w-full"
                            value={selected?.customer ?? ''}
                        />
                    </Field>
                    <Field
                        label="Tanggal pengiriman"
                        error={form.errors.delivery_date}
                    >
                        <input
                            required
                            type="date"
                            className="field w-full"
                            value={form.data.delivery_date}
                            onChange={(event) =>
                                form.setData(
                                    'delivery_date',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Kendaraan"
                        error={form.errors.vehicle_details}
                    >
                        <input
                            className="field w-full"
                            value={form.data.vehicle_details}
                            onChange={(event) =>
                                form.setData(
                                    'vehicle_details',
                                    event.target.value,
                                )
                            }
                            placeholder="Nomor polisi / tipe kendaraan"
                        />
                    </Field>
                    <Field
                        label="Alamat asal"
                        error={form.errors.origin_address}
                    >
                        <input
                            required
                            className="field w-full"
                            value={form.data.origin_address}
                            onChange={(event) =>
                                form.setData(
                                    'origin_address',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Alamat tujuan"
                        error={form.errors.destination_address}
                    >
                        <input
                            required
                            className="field w-full"
                            value={form.data.destination_address}
                            onChange={(event) =>
                                form.setData(
                                    'destination_address',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Nama pengemudi"
                        error={form.errors.driver_name}
                    >
                        <input
                            className="field w-full"
                            value={form.data.driver_name}
                            onChange={(event) =>
                                form.setData('driver_name', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Nama penerima"
                        error={form.errors.recipient_name}
                    >
                        <input
                            className="field w-full"
                            value={form.data.recipient_name}
                            onChange={(event) =>
                                form.setData(
                                    'recipient_name',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                </div>
                <section className="space-y-3">
                    <div className="flex items-center justify-between">
                        <h2 className="font-semibold">Item dan kuantitas</h2>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                form.setData('items', [
                                    ...form.data.items,
                                    {
                                        description: '',
                                        quantity: '1',
                                        unit: 'pcs',
                                    },
                                ])
                            }
                        >
                            <Plus className="mr-2 size-4" />
                            Tambah item
                        </Button>
                    </div>
                    {form.data.items.map((item, index) => (
                        <div
                            key={index}
                            className="grid gap-3 rounded-lg border border-divider p-3 lg:grid-cols-[1fr_160px_160px_auto]"
                        >
                            <Field
                                label="Deskripsi"
                                error={
                                    form.errors[`items.${index}.description`]
                                }
                            >
                                <input
                                    required
                                    className="field w-full"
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
                                label="Kuantitas"
                                error={form.errors[`items.${index}.quantity`]}
                            >
                                <input
                                    required
                                    min="0.0001"
                                    step="any"
                                    type="number"
                                    className="field w-full"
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
                                label="Satuan"
                                error={form.errors[`items.${index}.unit`]}
                            >
                                <input
                                    required
                                    className="field w-full"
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
                            <Button
                                type="button"
                                variant="ghost"
                                aria-label="Hapus item"
                                disabled={form.data.items.length === 1}
                                onClick={() =>
                                    form.setData(
                                        'items',
                                        form.data.items.filter(
                                            (_, i) => i !== index,
                                        ),
                                    )
                                }
                            >
                                <Trash2 className="size-4" />
                            </Button>
                        </div>
                    ))}
                </section>
                <Field label="Catatan" error={form.errors.notes}>
                    <textarea
                        rows={3}
                        className="field w-full"
                        value={form.data.notes}
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                    />
                </Field>
                <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                    Status setelah pencatatan adalah recorded. Ini bukan
                    konfirmasi penerimaan Customer.
                </p>
                <div className="flex justify-end">
                    <Button disabled={form.processing || !selected}>
                        Simpan Surat Jalan
                    </Button>
                </div>
            </form>
        </div>
    );
}
