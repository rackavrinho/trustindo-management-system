import { HrgaDevelopmentForm } from '@/components/hrga-development-form';
type Props =
    React.ComponentProps<typeof HrgaDevelopmentForm> extends infer P
        ? Omit<P, 'kind' | 'mode'>
        : never;
export default function Create(props: Props) {
    return <HrgaDevelopmentForm {...props} kind="medical" mode="create" />;
}
