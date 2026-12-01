import { Head, Link, router } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { FormEvent, useState } from 'react';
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
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Barang Perusahaan" />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title="Barang Perusahaan"
                    description="Inventaris administratif non-armada. Status active/inactive tidak menyatakan kondisi akuntansi atau pelepasan aset."
                />
                {canCreate && (
                    <Button asChild>
                        <Link href="/hr-ga/company-assets/create">
                            <Plus className="size-4" />
                            Tambah data
                        </Link>
                    </Button>
                )}
            </div>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                <Summary
                    title="Total Barang Perusahaan"
                    value={summary.total}
                />
                <Summary title="Aktif" value={summary.active} />
                <Summary title="Perlu dilengkapi" value="Belum ditentukan" />
                <Summary title="Baru" value="Belum ditentukan" />
                <Summary title="Tidak aktif" value={summary.inactive} />
            </div>
            <section className="panel space-y-4 p-4 sm:p-5">
                <form
                    onSubmit={submit}
                    className="grid gap-2 md:grid-cols-2 xl:grid-cols-5"
                >
                    <div className="flex min-w-0 gap-2 xl:col-span-2">
                        <Input
                            aria-label="Cari nomor atau nama barang"
                            placeholder="Cari nomor atau nama barang..."
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            aria-label="Cari"
                        >
                            <Search className="size-4" />
                            Cari
                        </Button>
                    </div>
                    <select
                        aria-label="Filter department"
                        className="field min-h-9 rounded-md px-3 text-sm"
                        value={departmentId}
                        onChange={(event) =>
                            setDepartmentId(event.target.value)
                        }
                    >
                        <option value="">Semua Department</option>
                        {departments.map((department) => (
                            <option key={department.id} value={department.id}>
                                {department.name}
                            </option>
                        ))}
                    </select>
                    <select
                        aria-label="Filter status"
                        className="field min-h-9 rounded-md px-3 text-sm"
                        value={status}
                        onChange={(event) => setStatus(event.target.value)}
                    >
                        <option value="">Semua Status</option>
                        <option value="active">Aktif</option>
                        <option value="inactive">Tidak aktif</option>
                    </select>
                    <div className="flex gap-2">
                        <select
                            aria-label="Filter jenis barang"
                            className="field min-h-9 min-w-0 flex-1 rounded-md px-3 text-sm"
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
                        <Button type="submit" variant="outline">
                            Filter
                        </Button>
                    </div>
                </form>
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
                    />
                )}
                <Pagination page={records} />
            </section>
        </div>
    );
}
function Summary({ title, value }: { title: string; value: number | string }) {
    return (
        <Card>
            <CardHeader className="pb-2">
                <CardTitle className="text-sm font-medium">{title}</CardTitle>
            </CardHeader>
            <CardContent className="text-2xl font-semibold">
                {value}
            </CardContent>
        </Card>
    );
}
