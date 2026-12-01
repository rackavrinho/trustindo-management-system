import { HrgaDevelopmentForm } from '@/components/hrga-development-form';
export default function Create(
    props: React.ComponentProps<typeof HrgaDevelopmentForm> extends infer P
        ? Omit<P, 'kind' | 'mode'>
        : never,
) {
    return <HrgaDevelopmentForm {...props} kind="training" mode="create" />;
}
