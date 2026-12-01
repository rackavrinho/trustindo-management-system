import { HrgaDevelopmentIndex } from '@/components/hrga-development-index';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'HR & GA', href: '/hr-ga' },
    { title: 'Training Karyawan', href: '/hr-ga/training' },
];
export default function Index(
    props: React.ComponentProps<typeof HrgaDevelopmentIndex>,
) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <HrgaDevelopmentIndex {...props} kind="training" />
        </AppLayout>
    );
}
