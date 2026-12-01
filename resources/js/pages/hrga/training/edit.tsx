import { HrgaDevelopmentForm } from '@/components/hrga-development-form';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'HR & GA', href: '/hr-ga' },
    { title: 'Training Karyawan', href: '/hr-ga/training' },
    { title: 'Koreksi', href: '#' },
];
export default function Edit(
    props: React.ComponentProps<typeof HrgaDevelopmentForm> extends infer P
        ? Omit<P, 'kind' | 'mode'>
        : never,
) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <HrgaDevelopmentForm {...props} kind="training" mode="edit" />
        </AppLayout>
    );
}
