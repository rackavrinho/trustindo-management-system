import { HrgaCompanyAssetForm } from '@/components/hrga-company-asset-form';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
type Props =
    React.ComponentProps<typeof HrgaCompanyAssetForm> extends infer P
        ? Omit<P, 'mode' | 'submissionToken' | 'canAssign' | 'employees'>
        : never;
export default function Edit(props: Props) {
    return (
        <AppLayout
            breadcrumbs={
                [
                    { title: 'HR & GA', href: '/hr-ga' },
                    {
                        title: 'Barang Perusahaan',
                        href: '/hr-ga/company-assets',
                    },
                    { title: 'Edit', href: '#' },
                ] satisfies BreadcrumbItem[]
            }
        >
            <HrgaCompanyAssetForm {...props} mode="edit" />
        </AppLayout>
    );
}
