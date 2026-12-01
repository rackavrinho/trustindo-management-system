import { HrgaDevelopmentShow } from '@/components/hrga-development-show';
type Props =
    React.ComponentProps<typeof HrgaDevelopmentShow> extends infer P
        ? Omit<P, 'kind'>
        : never;
export default function Show(props: Props) {
    return <HrgaDevelopmentShow {...props} kind="training" />;
}
