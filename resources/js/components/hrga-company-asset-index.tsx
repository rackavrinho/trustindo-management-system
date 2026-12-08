import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { FilterSheet } from '@/components/filter-sheet';
import { RecordEmpty } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';

type AssetRow = {
    id: number;
    asset_number: string;
    name: string;
    asset_type: string;
    department: string;
    custodian: string | null;
    location: string | null;
    status: 'active' | 'inactive';
    created_at: string;
};
type Props = {
    records: Paginated<AssetRow>;
    summary: { total: number; active: number; inactive: number };
    filters: {
        search: string;
        department_id: number | '';
        status: string;
        asset_type: string;
    };
    departments: { id: number; name: string }[];
    assetTypes: string[];
    canCreate: boolean;
    canUpdate: boolean;
};

export function HrgaCompanyAssetIndex({
    records,
    summary,
    filters,
    departments,
    assetTypes,
    canCreate,
    canUpdate,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [departmentId, setDepartmentId] = useState(
        String(filters.department_id),
    );
    const [status, setStatus] = useState(filters.status);
    const [assetType, setAssetType] = useState(filters.asset_type);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/hr-ga/company-assets',
            {
                search: search || undefined,
                department_id: departmentId || undefined,
                status: status || undefined,
                asset_type: assetType || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const reset = () => {
        setSearch('');
        setDepartmentId('');
        setStatus('');
        setAssetType('');
        router.get(
            '/hr-ga/company-assets',
            {},
            { preserveScroll: true, replace: true },
        );
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Barang Perusahaan" />
            <PageTitle
                title="Barang Perusahaan"
                description="Inventaris administratif non-armada. Status active/inactive tidak menyatakan kondisi akuntansi atau pelepasan aset."
            />
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                <Summary
                    title="Total Barang Perusahaan"
                    value={summary.total}
                />
                <Summary title="Aktif" value={summary.active} />
                <Summary title="Perlu dilengkapi" value={null} />
                <Summary title="Baru" value={null} />
                <Summary title="Tidak aktif" value={summary.inactive} />
            </div>
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex flex-col justify-end gap-2 border-b border-divider pb-4 sm:flex-row">
                    <FilterSheet
                        title="Filter Barang Perusahaan"
                        description="Cari barang berdasarkan nama, department, status, atau jenis."
                        onApply={submit}
                        onReset={reset}
                    >
                        <section className="space-y-4 rounded-xl border border-divider p-4">
                            <label className="block">
                                <span className="label">Pencarian</span>
                                <Input
                                    aria-label="Cari nomor atau nama barang"
                                    placeholder="Nomor atau nama barang"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                />
                            </label>
                            <label className="block">
                                <span className="label">Department</span>
                                <select
                                    aria-label="Filter department"
                                    className="field min-h-10 w-full rounded-md px-3 text-sm"
                                    value={departmentId}
                                    onChange={(event) =>
                                        setDepartmentId(event.target.value)
                                    }
                                >
                                    <option value="">Semua Department</option>
                                    {departments.map((department) => (
                                        <option
                                            key={department.id}
                                            value={department.id}
                                        >
                                            {department.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="block">
                                <span className="label">Status</span>
                                <select
                                    aria-label="Filter status"
                                    className="field min-h-10 w-full rounded-md px-3 text-sm"
                                    value={status}
                                    onChange={(event) =>
                                        setStatus(event.target.value)
                                    }
                                >
                                    <option value="">Semua Status</option>
                                    <option value="active">Aktif</option>
                                    <option value="inactive">
                                        Tidak aktif
                                    </option>
                                </select>
                            </label>
                            <label className="block">
                                <span className="label">Jenis barang</span>
                                <select
                                    aria-label="Filter jenis barang"
                                    className="field min-h-10 w-full rounded-md px-3 text-sm"
                                    value={assetType}
                                    onChange={(event) =>
                                        setAssetType(event.target.value)
                                    }
                                >
                                    <option value="">Semua Jenis</option>
                                    {assetTypes.map((type) => (
                                        <option key={type} value={type}>
                                            {type}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        </section>
                    </FilterSheet>
                    {canCreate && (
                        <Button asChild>
                            <Link href="/hr-ga/company-assets/create">
                                <Plus className="size-4" />
                                Tambah data
                            </Link>
                        </Button>
                    )}
                </div>
                {records.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm"
                        role="region"
                        aria-label="Daftar barang perusahaan"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[950px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Nomor</th>
                                    <th className="p-3">Nama Barang</th>
                                    <th className="p-3">Jenis</th>
                                    <th className="p-3">Department</th>
                                    <th className="p-3">Penanggung jawab</th>
                                    <th className="p-3">Lokasi</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {records.data.map((asset) => (
                                    <tr
                                        key={asset.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            {asset.asset_number}
                                        </td>
                                        <td className="p-3 font-medium">
                                            <Link
                                                href={`/hr-ga/company-assets/${asset.id}`}
                                                className="text-primary hover:underline"
                                            >
                                                {asset.name}
                                            </Link>
                                        </td>
                                        <td className="p-3">
                                            {asset.asset_type}
                                        </td>
                                        <td className="p-3">
                                            {asset.department}
                                        </td>
                                        <td className="p-3">
                                            {asset.custodian ?? '—'}
                                        </td>
                                        <td className="p-3">
                                            {asset.location ?? '—'}
                                        </td>
                                        <td className="p-3">
                                            <span
                                                className={`rounded-full px-2 py-1 text-xs ${asset.status === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-muted text-muted-foreground'}`}
                                            >
                                                {asset.status === 'active'
                                                    ? 'Aktif'
                                                    : 'Tidak aktif'}
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            <Link
                                                href={`/hr-ga/company-assets/${asset.id}`}
                                            >
                                                Detail
                                            </Link>
                                            {canUpdate && (
                                                <>
                                                    {' '}
                                                    ·{' '}
                                                    <Link
                                                        href={`/hr-ga/company-assets/${asset.id}/edit`}
                                                    >
                                                        Edit
                                                    </Link>
                                                </>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <RecordEmpty
                        title="Belum ada barang"
                        description="Data yang sesuai dengan pencarian dan filter akan muncul di sini."
                        createHref={
                            canCreate
                                ? '/hr-ga/company-assets/create'
                                : undefined
                        }
                        createLabel="Tambah data"
                    />
                )}
                <Pagination page={records} />
            </section>
        </div>
    );
}
function Summary({ title, value }: { title: string; value: number | null }) {
    return (
        <Card className="gap-2 py-4">
            <CardHeader className="px-4 pb-0">
                <CardTitle className="text-sm font-normal text-muted-foreground">
                    {title}
                </CardTitle>
            </CardHeader>
            <CardContent className="px-4 text-lg font-semibold">
                {value === null ? (
                    <span className="text-sm font-normal text-muted-foreground">
                        Belum ditentukan
                    </span>
                ) : (
                    value
                )}
            </CardContent>
        </Card>
    );
}
