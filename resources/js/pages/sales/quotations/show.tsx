import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { SnapshotPanel } from '@/components/sales-records';
import { PageTitle } from '@/components/workspace';
import { formatDate, formatMoney } from '@/lib/sales-format';

type Quotation = {
    id: number;
    quotation_uuid: string;
    title: string | null;
    customer: string | null;
    source_type?: string;
    source_calculation_uuid?: string;
    sensitive_details: boolean;
    status: string;
    currency: string;
    total_amount: string;
    created_at: string;
    released_at: string | null;
    released_by: string | null;
    customer_snapshot?: Record<string, unknown>;
    source_snapshot?: Record<string, unknown>;
    price_snapshot?: Record<string, unknown>;
    department?: string;
};
type Department = { id: number; name: string; code: string };
type HistoricalEvidenceType = 'source_calculation' | 'external_document';
type Props = {
    quotation: Quotation;
    canRelease: boolean;
    statusMessage: string | null;
    canAssignHistoricalDepartment: boolean;
    assignmentDepartments: Department[];
};

export default function QuotationShow({
    quotation,
    canRelease,
    statusMessage,
    canAssignHistoricalDepartment,
    assignmentDepartments,
}: Props) {
    const releaseForm = useForm({});
    const assignmentForm = useForm({
        department_id: '',
        evidence_reference: '',
        evidence_type: 'source_calculation' as HistoricalEvidenceType,
        manual_review_confirmed: false,
        reason: '',
    });
    const [releaseError, setReleaseError] = useState<string | null>(null);
    const isDraft = quotation.status === 'draft';

    function releaseQuotation() {
        setReleaseError(null);
        if (!window.confirm('Release quotation ini sekarang?')) return;

        releaseForm.post(`/sales/quotations/${quotation.id}/release`, {
            preserveScroll: true,
            onError: (errors) => {
                setReleaseError(
                    errors.quotation ??
                        'Quotation tidak dapat di-release. Muat ulang halaman dan periksa statusnya.',
                );
            },
        });
    }

    function assignHistoricalDepartment(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        assignmentForm.patch(`/sales/quotations/${quotation.id}/department`, {
            preserveScroll: true,
        });
    }

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Detail Quotation" />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title={quotation.title || 'Quotation'}
                    description={quotation.quotation_uuid}
                />
                <Button asChild variant="outline">
                    <Link href="/sales/quotations">Daftar Quotation</Link>
                </Button>
            </div>
            {statusMessage && (
                <p
                    role="status"
                    className="rounded-lg border border-border bg-card p-3 text-sm"
                >
                    {statusMessage}
                </p>
            )}
            {releaseError && (
                <p
                    role="alert"
                    className="rounded-lg border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
                >
                    {releaseError}
                </p>
            )}
            <section className="panel grid gap-5 p-5 sm:grid-cols-2 xl:grid-cols-3">
                {quotation.department !== undefined && (
                    <div>
                        <p className="text-xs text-muted-foreground">
                            Department pemilik dokumen
                        </p>
                        <p className="mt-1 font-semibold">
                            {quotation.department}
                        </p>
                    </div>
                )}
                <div>
                    <p className="text-xs text-muted-foreground">Customer</p>
                    <p className="mt-1 font-semibold">
                        {quotation.customer ?? '—'}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        Quotation · {quotation.quotation_uuid}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Sumber kalkulasi
                    </p>
                    <p className="mt-1 font-semibold capitalize">
                        {quotation.source_type}
                    </p>
                    {quotation.sensitive_details && (
                        <p className="text-xs break-all text-muted-foreground">
                            {quotation.source_calculation_uuid}
                        </p>
                    )}
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">Status</p>
                    <span className="mt-2 inline-block rounded-full border border-divider px-2.5 py-1 text-xs">
                        {quotation.status === 'released' ? 'Released' : 'Draft'}
                    </span>
                    <p className="mt-2 text-xs text-muted-foreground">
                        {quotation.status === 'released'
                            ? 'Quotation telah di-release.'
                            : 'Quotation masih draft dan belum di-release.'}
                    </p>
                    {quotation.released_at && (
                        <p className="mt-1 text-xs text-muted-foreground">
                            Dirilis {formatDate(quotation.released_at)}
                            {quotation.released_by
                                ? ` oleh ${quotation.released_by}`
                                : ''}
                        </p>
                    )}
                    {canRelease && isDraft && (
                        <Button
                            className="mt-3"
                            size="sm"
                            onClick={releaseQuotation}
                            disabled={releaseForm.processing}
                        >
                            {releaseForm.processing
                                ? 'Memproses…'
                                : 'Release Quotation'}
                        </Button>
                    )}
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Tanggal dibuat
                    </p>
                    <p className="mt-1">{formatDate(quotation.created_at)}</p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Total snapshot · {quotation.currency}
                    </p>
                    <p className="mt-1 text-xl font-bold">
                        {formatMoney(
                            quotation.total_amount,
                            quotation.currency,
                        )}
                    </p>
                </div>
            </section>
            {canAssignHistoricalDepartment && (
                <form
                    className="panel max-w-3xl space-y-4 p-5"
                    onSubmit={assignHistoricalDepartment}
                >
                    <h2 className="font-semibold">
                        Penetapan Department historis
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Isi referensi bukti bisnis yang telah ditinjau dan
                        alasan penetapan. Sumber kalkulasi harus menunjukkan
                        Department yang sama.
                    </p>
                    <label className="block">
                        <span className="label">Department</span>
                        <select
                            required
                            className="field w-full"
                            value={assignmentForm.data.department_id}
                            onChange={(event) =>
                                assignmentForm.setData(
                                    'department_id',
                                    event.target.value,
                                )
                            }
                        >
                            <option value="">Pilih Department</option>
                            {assignmentDepartments.map((department) => (
                                <option
                                    key={department.id}
                                    value={department.id}
                                >
                                    {department.name}
                                </option>
                            ))}
                        </select>
                        {assignmentForm.errors.department_id && (
                            <span className="text-sm text-destructive">
                                {assignmentForm.errors.department_id}
                            </span>
                        )}
                    </label>
                    <label className="block">
                        <span className="label">Jenis bukti</span>
                        <select
                            required
                            className="field w-full"
                            value={assignmentForm.data.evidence_type}
                            onChange={(event) => {
                                assignmentForm.setData(
                                    'evidence_type',
                                    event.target
                                        .value as HistoricalEvidenceType,
                                );
                                assignmentForm.setData(
                                    'manual_review_confirmed',
                                    false,
                                );
                            }}
                        >
                            <option value="source_calculation">
                                Kalkulasi sumber
                            </option>
                            <option value="external_document">
                                Dokumen eksternal
                            </option>
                        </select>
                        {assignmentForm.errors.evidence_type && (
                            <span className="text-sm text-destructive">
                                {assignmentForm.errors.evidence_type}
                            </span>
                        )}
                    </label>
                    {assignmentForm.data.evidence_type ===
                        'external_document' && (
                        <label className="flex items-start gap-2 text-sm">
                            <input
                                type="checkbox"
                                required
                                checked={
                                    assignmentForm.data.manual_review_confirmed
                                }
                                onChange={(event) =>
                                    assignmentForm.setData(
                                        'manual_review_confirmed',
                                        event.target.checked,
                                    )
                                }
                            />
                            <span>
                                Saya telah meninjau dokumen eksternal dan
                                memiliki izin untuk menetapkan Department.
                                {assignmentForm.errors
                                    .manual_review_confirmed && (
                                    <span className="block text-destructive">
                                        {
                                            assignmentForm.errors
                                                .manual_review_confirmed
                                        }
                                    </span>
                                )}
                            </span>
                        </label>
                    )}
                    <label className="block">
                        <span className="label">Referensi bukti bisnis</span>
                        <span className="mb-1 block text-xs text-muted-foreground">
                            {assignmentForm.data.evidence_type ===
                            'source_calculation'
                                ? 'Masukkan UUID kalkulasi sumber dengan Department SALES yang sama.'
                                : 'Masukkan nomor atau referensi dokumen eksternal yang telah ditinjau.'}
                        </span>
                        <input
                            required
                            maxLength={200}
                            className="field w-full"
                            value={assignmentForm.data.evidence_reference}
                            onChange={(event) =>
                                assignmentForm.setData(
                                    'evidence_reference',
                                    event.target.value,
                                )
                            }
                        />
                        {assignmentForm.errors.evidence_reference && (
                            <span className="text-sm text-destructive">
                                {assignmentForm.errors.evidence_reference}
                            </span>
                        )}
                    </label>
                    <label className="block">
                        <span className="label">Alasan</span>
                        <textarea
                            required
                            maxLength={1000}
                            className="field min-h-24 w-full"
                            value={assignmentForm.data.reason}
                            onChange={(event) =>
                                assignmentForm.setData(
                                    'reason',
                                    event.target.value,
                                )
                            }
                        />
                        {assignmentForm.errors.reason && (
                            <span className="text-sm text-destructive">
                                {assignmentForm.errors.reason}
                            </span>
                        )}
                    </label>
                    <Button
                        type="submit"
                        disabled={
                            assignmentForm.processing ||
                            assignmentDepartments.length === 0
                        }
                    >
                        Tetapkan Department
                    </Button>
                </form>
            )}
            {quotation.sensitive_details && (
                <>
                    <SnapshotPanel
                        title="Snapshot Customer"
                        data={quotation.customer_snapshot ?? {}}
                    />
                    <SnapshotPanel
                        title="Snapshot sumber kalkulasi"
                        data={quotation.source_snapshot ?? {}}
                    />
                    <SnapshotPanel
                        title="Snapshot harga (tanpa hitung ulang markup)"
                        data={quotation.price_snapshot ?? {}}
                    />
                </>
            )}
        </div>
    );
}
