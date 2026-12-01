import { HrgaDevelopmentForm } from '@/components/hrga-development-form';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
type Props =
    React.ComponentProps<typeof HrgaDevelopmentForm> extends infer P
        ? Omit<P, 'kind' | 'mode'>
        : never;
export default function Create(props: Props) {
    return (
        <AppLayout
            breadcrumbs={
                [
                    { title: 'HR & GA', href: '/hr-ga' },
                    { title: 'Medical', href: '/hr-ga/medical' },
                    { title: 'Tambah', href: '#' },
                ] satisfies BreadcrumbItem[]
            }
        >
            <HrgaDevelopmentForm {...props} kind="medical" mode="create" />
        </AppLayout>
    );
}
