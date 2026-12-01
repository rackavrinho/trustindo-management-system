import { HrgaCompanyAssetShow } from '@/components/hrga-company-asset-show';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
export default function Show(
    props: React.ComponentProps<typeof HrgaCompanyAssetShow>,
) {
    return (
        <AppLayout
            breadcrumbs={
                [
                    { title: 'HR & GA', href: '/hr-ga' },
                    {
                        title: 'Barang Perusahaan',
                        href: '/hr-ga/company-assets',
                    },
                    { title: 'Detail', href: '#' },
                ] satisfies BreadcrumbItem[]
            }
        >
            <HrgaCompanyAssetShow {...props} />
        </AppLayout>
    );
}
