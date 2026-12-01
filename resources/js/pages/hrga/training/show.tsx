import { HrgaDevelopmentShow } from '@/components/hrga-development-show';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
type Props =
    React.ComponentProps<typeof HrgaDevelopmentShow> extends infer P
        ? Omit<P, 'kind'>
        : never;
export default function Show(props: Props) {
    return (
        <AppLayout
            breadcrumbs={
                [
                    { title: 'HR & GA', href: '/hr-ga' },
                    { title: 'Training Karyawan', href: '/hr-ga/training' },
                    { title: 'Detail', href: '#' },
                ] satisfies BreadcrumbItem[]
            }
        >
            <HrgaDevelopmentShow {...props} kind="training" />
        </AppLayout>
    );
}
