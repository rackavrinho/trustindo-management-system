import { HrgaDevelopmentIndex } from '@/components/hrga-development-index';
export default function Index(
    props: React.ComponentProps<typeof HrgaDevelopmentIndex>,
) {
    return <HrgaDevelopmentIndex {...props} kind="training" />;
}
