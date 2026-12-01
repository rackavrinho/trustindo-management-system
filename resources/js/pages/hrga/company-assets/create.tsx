import { HrgaCompanyAssetForm } from '@/components/hrga-company-asset-form';
type Props =
    React.ComponentProps<typeof HrgaCompanyAssetForm> extends infer P
        ? Omit<P, 'mode'>
        : never;
export default function Create(props: Props) {
    return <HrgaCompanyAssetForm {...props} mode="create" />;
}
