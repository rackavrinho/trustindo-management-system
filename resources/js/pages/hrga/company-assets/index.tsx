import { HrgaCompanyAssetIndex } from '@/components/hrga-company-asset-index';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'HR & GA', href: '/hr-ga' },
    { title: 'Barang Perusahaan', href: '/hr-ga/company-assets' },
];
export default function Index(
    props: React.ComponentProps<typeof HrgaCompanyAssetIndex>,
) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <HrgaCompanyAssetIndex {...props} />
        </AppLayout>
    );
}
