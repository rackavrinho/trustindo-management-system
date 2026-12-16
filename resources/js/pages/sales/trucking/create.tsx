import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Errors, Field, PageTitle } from '@/components/workspace';

type Destination = { name: string; address: string; distance_km: string };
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

export default function TruckingCreate({
    customers,
    departments,
    departmentOwnershipEnabled,
    canChooseDepartment,
}: Props) {
    const form = useForm({
        department_id: '',
        customer_id: '',
        vehicle_unit: '',
        pickup: { name: '', address: '' },
        destinations: [
            { name: '', address: '', distance_km: '' },
        ] as Destination[],
        distance_km: '',
        toll_cost: '0.00',
        operational_parameters: {
            fuel_price_per_liter: '',
            fuel_efficiency_km_per_liter: '',
            working_hours: '',
        },
        costs: [
            {
                code: 'base',
                label: 'Biaya operasional',
                amount: '0.00',
                quantity: '1',
                unit: 'trip',
            },
        ] as Cost[],
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/sales/trucking', { preserveScroll: true });
    };
    const updateDestination = (
        index: number,
        key: keyof Destination,
        value: string,
    ) =>
        form.setData(
            'destinations',
            form.data.destinations.map((item, i) =>
                i === index ? { ...item, [key]: value } : item,
            ),
        );
    const updateCost = (index: number, key: keyof Cost, value: string) =>
        form.setData(
            'costs',
            form.data.costs.map((item, i) =>
                i === index ? { ...item, [key]: value } : item,
            ),
        );
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Kalkulasi Trucking Baru" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Kalkulasi Trucking Baru"
                    description="Masukkan rute dan modal. Harga final dihitung oleh backend saat snapshot disimpan."
                />
                <Button asChild variant="outline">
                    <Link href="/sales/trucking">Kembali</Link>
                </Button>
            </div>
            <form className="panel space-y-6 p-5" onSubmit={submit}>
                <Errors errors={form.errors} />
                <div className="grid gap-4 md:grid-cols-2">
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
                    <Field
                        label="Unit kendaraan"
                        error={form.errors.vehicle_unit}
                    >
                        <input
                            required
                            className="field w-full"
                            value={form.data.vehicle_unit}
                            onChange={(event) =>
                                form.setData('vehicle_unit', event.target.value)
                            }
                            placeholder="Contoh: CDD Box"
                        />
                    </Field>
                </div>
                <section className="space-y-4">
                    <h2 className="text-lg font-semibold">Pickup</h2>
                    <div className="grid gap-4 md:grid-cols-2">
                        <Field
                            label="Nama lokasi pickup"
                            error={form.errors['pickup.name']}
                        >
                            <input
                                required
                                className="field w-full"
                                value={form.data.pickup.name}
                                onChange={(event) =>
                                    form.setData('pickup', {
                                        ...form.data.pickup,
                                        name: event.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field
                            label="Alamat pickup"
                            error={form.errors['pickup.address']}
                        >
                            <input
                                className="field w-full"
                                value={form.data.pickup.address}
                                onChange={(event) =>
                                    form.setData('pickup', {
                                        ...form.data.pickup,
                                        address: event.target.value,
                                    })
                                }
                            />
                        </Field>
                    </div>
                </section>
                <section className="space-y-4">
                    <div className="flex items-center justify-between">
                        <h2 className="text-lg font-semibold">Destinasi</h2>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                form.setData('destinations', [
                                    ...form.data.destinations,
                                    { name: '', address: '', distance_km: '' },
                                ])
                            }
                        >
                            <Plus className="mr-2 size-4" />
                            Tambah tujuan
                        </Button>
                    </div>
                    {form.data.destinations.map((destination, index) => (
                        <div
                            key={index}
                            className="grid gap-3 rounded-lg border border-divider p-4 lg:grid-cols-[1fr_1.5fr_150px_auto]"
                        >
                            <Field
                                label={`Nama tujuan ${index + 1}`}
                                error={
                                    form.errors[`destinations.${index}.name`]
                                }
                            >
                                <input
                                    required
                                    className="field w-full"
                                    value={destination.name}
                                    onChange={(event) =>
                                        updateDestination(
                                            index,
                                            'name',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="Alamat"
                                error={
                                    form.errors[`destinations.${index}.address`]
                                }
                            >
                                <input
                                    className="field w-full"
                                    value={destination.address}
                                    onChange={(event) =>
                                        updateDestination(
                                            index,
                                            'address',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="Jarak (km)"
                                error={
                                    form.errors[
                                        `destinations.${index}.distance_km`
                                    ]
                                }
                            >
                                <input
                                    required
                                    min="0.0001"
                                    step="any"
                                    type="number"
                                    className="field w-full"
                                    value={destination.distance_km}
                                    onChange={(event) =>
                                        updateDestination(
                                            index,
                                            'distance_km',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Button
                                type="button"
                                aria-label="Hapus tujuan"
                                variant="ghost"
                                disabled={form.data.destinations.length === 1}
                                onClick={() =>
                                    form.setData(
                                        'destinations',
                                        form.data.destinations.filter(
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
                <div className="space-y-3">
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <Field
                            label="Jarak total (km, opsional)"
                            error={form.errors.distance_km}
                        >
                            <input
                                min="0.0001"
                                step="any"
                                type="number"
                                className="field w-full"
                                value={form.data.distance_km}
                                onChange={(event) =>
                                    form.setData(
                                        'distance_km',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field label="Biaya tol" error={form.errors.toll_cost}>
                            <input
                                min="0"
                                step="0.01"
                                type="number"
                                className="field w-full"
                                value={form.data.toll_cost}
                                onChange={(event) =>
                                    form.setData(
                                        'toll_cost',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="Harga BBM / liter (referensi)"
                            error={
                                form.errors[
                                    'operational_parameters.fuel_price_per_liter'
                                ]
                            }
                        >
                            <input
                                min="0.0001"
                                step="any"
                                type="number"
                                className="field w-full"
                                value={
                                    form.data.operational_parameters
                                        .fuel_price_per_liter
                                }
                                onChange={(event) =>
                                    form.setData('operational_parameters', {
                                        ...form.data.operational_parameters,
                                        fuel_price_per_liter:
                                            event.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field
                            label="Efisiensi BBM (km/liter)"
                            error={
                                form.errors[
                                    'operational_parameters.fuel_efficiency_km_per_liter'
                                ]
                            }
                        >
                            <input
                                min="0.0001"
                                step="any"
                                type="number"
                                className="field w-full"
                                value={
                                    form.data.operational_parameters
                                        .fuel_efficiency_km_per_liter
                                }
                                onChange={(event) =>
                                    form.setData('operational_parameters', {
                                        ...form.data.operational_parameters,
                                        fuel_efficiency_km_per_liter:
                                            event.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field
                            label="Jam operasional (referensi)"
                            error={
                                form.errors[
                                    'operational_parameters.working_hours'
                                ]
                            }
                        >
                            <input
                                min="0.0001"
                                step="any"
                                type="number"
                                className="field w-full"
                                value={
                                    form.data.operational_parameters
                                        .working_hours
                                }
                                onChange={(event) =>
                                    form.setData('operational_parameters', {
                                        ...form.data.operational_parameters,
                                        working_hours: event.target.value,
                                    })
                                }
                            />
                        </Field>
                    </div>
                    <p className="rounded-lg border border-divider bg-muted/40 p-3 text-sm text-muted-foreground">
                        Jarak, harga dan efisiensi BBM, serta jam operasional
                        disimpan sebagai referensi dan belum memengaruhi harga.
                        Harga dihitung dari rincian biaya modal yang diisi,
                        biaya tol, dan markup sementara.
                    </p>
                </div>
                <section className="space-y-4">
                    <div className="flex items-center justify-between">
                        <h2 className="text-lg font-semibold">
                            Rincian biaya modal
                        </h2>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                form.setData('costs', [
                                    ...form.data.costs,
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
                    {form.data.costs.map((cost, index) => (
                        <div
                            key={index}
                            className="grid gap-3 rounded-lg border border-divider p-4 xl:grid-cols-[0.7fr_1.2fr_1fr_120px_120px_auto]"
                        >
                            <Field
                                label="Kode"
                                error={form.errors[`costs.${index}.code`]}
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
                                label="Komponen"
                                error={form.errors[`costs.${index}.label`]}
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
                                error={form.errors[`costs.${index}.amount`]}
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
                                label="Kuantitas"
                                error={form.errors[`costs.${index}.quantity`]}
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
                            <Field
                                label="Satuan"
                                error={form.errors[`costs.${index}.unit`]}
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
                                aria-label="Hapus biaya"
                                variant="ghost"
                                disabled={form.data.costs.length === 1}
                                onClick={() =>
                                    form.setData(
                                        'costs',
                                        form.data.costs.filter(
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
                <div className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                    Markup sementara mengikuti konfigurasi backend. Hasil ini
                    merupakan kalkulasi internal, bukan quotation resmi atau
                    approval.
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
