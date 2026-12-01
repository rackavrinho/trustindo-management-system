import { HrgaDevelopmentForm } from '@/components/hrga-development-form';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'HR & GA', href: '/hr-ga' },
    { title: 'Training Karyawan', href: '/hr-ga/training' },
    { title: 'Tambah', href: '/hr-ga/training/create' },
];
export default function Create(
    props: React.ComponentProps<typeof HrgaDevelopmentForm> extends infer P
        ? Omit<P, 'kind' | 'mode'>
        : never,
) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <HrgaDevelopmentForm {...props} kind="training" mode="create" />
        </AppLayout>
    );
}
