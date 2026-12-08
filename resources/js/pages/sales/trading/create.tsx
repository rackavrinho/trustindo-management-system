import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Errors, Field, PageTitle } from '@/components/workspace';

type Item = {
    name: string;
    description: string;
    quantity: string;
    unit: string;
    capital_price: string;
};
type Cost = {
    code: string;
    label: string;
    amount: string;
    quantity: string;
    unit: string;
};
type Props = {
    customers: { id: number; name: string }[];
    departments: { id: number; name: string }[];
    departmentOwnershipEnabled: boolean;
    canChooseDepartment: boolean;
};

export default function TradingCreate({
    customers,
    departments,
    departmentOwnershipEnabled,
    canChooseDepartment,
}: Props) {
    const form = useForm({
        department_id: '',
        customer_id: '',
        transaction_name: '',
        currency: 'IDR',
        items: [
            {
                name: '',
                description: '',
                quantity: '1',
                unit: 'pcs',
                capital_price: '0.00',
            },
        ] as Item[],
        additional_costs: [] as Cost[],
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/sales/trading', { preserveScroll: true });
    };
    const updateItem = (index: number, key: keyof Item, value: string) =>
        form.setData(
            'items',
            form.data.items.map((item, i) =>
                i === index ? { ...item, [key]: value } : item,
            ),
        );
    const updateCost = (index: number, key: keyof Cost, value: string) =>
        form.setData(
            'additional_costs',
            form.data.additional_costs.map((item, i) =>
                i === index ? { ...item, [key]: value } : item,
            ),
        );
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Kalkulasi Trading Baru" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Kalkulasi Trading Baru"
                    description="Masukkan modal item dan biaya. Perhitungan harga final dilakukan di backend."
                />
                <Button asChild variant="outline">
                    <Link href="/sales/trading">Kembali</Link>
                </Button>
            </div>
            <form className="panel space-y-6 p-5" onSubmit={submit}>
                <Errors errors={form.errors} />
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {departmentOwnershipEnabled && canChooseDepartment && (
                        <Field
                            label="Department pemilik"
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
                                <option value="">Pilih Department Sales</option>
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
                        label="Nama transaksi"
                        error={form.errors.transaction_name}
                    >
                        <input
                            required
                            maxLength={200}
                            className="field w-full"
                            value={form.data.transaction_name}
                            onChange={(event) =>
                                form.setData(
                                    'transaction_name',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Customer (opsional)"
                        error={form.errors.customer_id}
                    >
                        <select
                            className="field w-full"
                            value={form.data.customer_id}
                            onChange={(event) =>
                                form.setData('customer_id', event.target.value)
                            }
                        >
                            <option value="">Tanpa Customer</option>
                            {customers.map((customer) => (
                                <option key={customer.id} value={customer.id}>
                                    {customer.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Mata uang">
                        <input readOnly className="field w-full" value="IDR" />
                    </Field>
                </div>
                <section className="space-y-4">
                    <div className="flex items-center justify-between">
                        <h2 className="text-lg font-semibold">
                            Item barang / jasa
                        </h2>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                form.setData('items', [
                                    ...form.data.items,
                                    {
                                        name: '',
                                        description: '',
                                        quantity: '1',
                                        unit: 'pcs',
                                        capital_price: '0.00',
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
                            className="grid gap-3 rounded-lg border border-divider p-4 sm:grid-cols-2 2xl:grid-cols-5"
                        >
                            <Field
                                label={`Nama item ${index + 1}`}
                                error={form.errors[`items.${index}.name`]}
                            >
                                <input
                                    required
                                    className="field w-full"
                                    value={item.name}
                                    onChange={(event) =>
                                        updateItem(
                                            index,
                                            'name',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="Deskripsi"
                                error={
                                    form.errors[`items.${index}.description`]
                                }
                            >
                                <input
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
                                label="Quantity"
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
                                error={form.errors[`items.${index}.unit`]}
                            >
                                <input
                                    required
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
                            <div className="flex items-end gap-2">
                                <Field
                                    label="Harga modal / unit"
                                    error={
                                        form.errors[
                                            `items.${index}.capital_price`
                                        ]
                                    }
                                >
                                    <input
                                        required
                                        min="0"
                                        step="0.01"
                                        type="number"
                                        className="field w-full"
                                        value={item.capital_price}
                                        onChange={(event) =>
                                            updateItem(
                                                index,
                                                'capital_price',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Button
                                    type="button"
                                    aria-label="Hapus item"
                                    variant="ghost"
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
                        </div>
                    ))}
                </section>
                <section className="space-y-4">
                    <div className="flex items-center justify-between">
                        <h2 className="text-lg font-semibold">
                            Biaya tambahan
                        </h2>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                form.setData('additional_costs', [
                                    ...form.data.additional_costs,
                                    {
                                        code: '',
                                        label: '',
                                        amount: '0.00',
                                        quantity: '1',
                                        unit: '',
                                    },
                                ])
                            }
                        >
                            <Plus className="mr-2 size-4" />
                            Tambah biaya
                        </Button>
                    </div>
                    {form.data.additional_costs.map((cost, index) => (
                        <div
                            key={index}
                            className="grid gap-3 rounded-lg border border-divider p-4 sm:grid-cols-2 2xl:grid-cols-5"
                        >
                            <Field
                                label="Kode biaya"
                                error={
                                    form.errors[
                                        `additional_costs.${index}.code`
                                    ]
                                }
                            >
                                <input
                                    required
                                    className="field w-full"
                                    value={cost.code}
                                    onChange={(event) =>
                                        updateCost(
                                            index,
                                            'code',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="Nama biaya"
                                error={
                                    form.errors[
                                        `additional_costs.${index}.label`
                                    ]
                                }
                            >
                                <input
                                    required
                                    className="field w-full"
                                    value={cost.label}
                                    onChange={(event) =>
                                        updateCost(
                                            index,
                                            'label',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="Harga satuan"
                                error={
                                    form.errors[
                                        `additional_costs.${index}.amount`
                                    ]
                                }
                            >
                                <input
                                    required
                                    min="0"
                                    step="0.01"
                                    type="number"
                                    className="field w-full"
                                    value={cost.amount}
                                    onChange={(event) =>
                                        updateCost(
                                            index,
                                            'amount',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="Quantity"
                                error={
                                    form.errors[
                                        `additional_costs.${index}.quantity`
                                    ]
                                }
                            >
                                <input
                                    required
                                    min="0.0001"
                                    step="any"
                                    type="number"
                                    className="field w-full"
                                    value={cost.quantity}
                                    onChange={(event) =>
                                        updateCost(
                                            index,
                                            'quantity',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <div className="flex items-end gap-2">
                                <Field
                                    label="Satuan"
                                    error={
                                        form.errors[
                                            `additional_costs.${index}.unit`
                                        ]
                                    }
                                >
                                    <input
                                        className="field w-full"
                                        value={cost.unit}
                                        onChange={(event) =>
                                            updateCost(
                                                index,
                                                'unit',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Button
                                    type="button"
                                    aria-label="Hapus item biaya"
                                    variant="ghost"
                                    onClick={() =>
                                        form.setData(
                                            'additional_costs',
                                            form.data.additional_costs.filter(
                                                (_, i) => i !== index,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 className="size-4" />
                                </Button>
                            </div>
                        </div>
                    ))}
                </section>
                <div className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                    Status hasil awal Draft. Markup 25% adalah asumsi
                    konfigurasi sementara. Approval dan pengiriman resmi belum
                    tersedia.
                </div>
                <div className="flex justify-end">
                    <Button type="submit" disabled={form.processing}>
                        Simpan Kalkulasi
                    </Button>
                </div>
            </form>
        </div>
    );
}
