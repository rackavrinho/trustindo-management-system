import { HrgaCompanyAssetForm } from '@/components/hrga-company-asset-form';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
type Props =
    React.ComponentProps<typeof HrgaCompanyAssetForm> extends infer P
        ? Omit<P, 'mode'>
        : never;
export default function Create(props: Props) {
    return (
        <AppLayout
            breadcrumbs={
                [
                    { title: 'HR & GA', href: '/hr-ga' },
                    {
                        title: 'Barang Perusahaan',
                        href: '/hr-ga/company-assets',
                    },
                    { title: 'Tambah', href: '#' },
                ] satisfies BreadcrumbItem[]
            }
        >
            <HrgaCompanyAssetForm {...props} mode="create" />
        </AppLayout>
    );
}
