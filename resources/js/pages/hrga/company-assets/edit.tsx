import { HrgaCompanyAssetForm } from '@/components/hrga-company-asset-form';
type Props =
    React.ComponentProps<typeof HrgaCompanyAssetForm> extends infer P
        ? Omit<P, 'mode' | 'submissionToken' | 'canAssign' | 'employees'>
        : never;
export default function Edit(props: Props) {
    return <HrgaCompanyAssetForm {...props} mode="edit" />;
}
