export function formatMoney(
    value: string | number | null | undefined,
    currency = 'IDR',
): string {
    if (value === null || value === undefined || value === '') return '—';
    const amount = Number(value);
    if (!Number.isFinite(amount)) return `${currency} ${value}`;
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency,
        maximumFractionDigits: 2,
    }).format(amount);
}

export function formatMarkupPercent(value: unknown): string {
    if (typeof value === 'number') {
        return Number.isFinite(value) ? String(value) : '—';
    }

    if (typeof value === 'string' && /^[+-]?(?:\d+\.?\d*|\.\d+)$/.test(value)) {
        return value;
    }

    return '—';
}

export function formatDate(value: string | null | undefined): string {
    if (!value) return '—';
    const date = new Date(value);
    return Number.isNaN(date.getTime())
        ? value
        : new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' }).format(
              date,
          );
}

export function statusLabel(status: string): string {
    return (
        (
            {
                draft: 'Draft',
                submitted: 'Menunggu Persetujuan',
                ready_for_review: 'Siap Ditinjau',
                approved: 'Disetujui',
                rejected: 'Ditolak',
                revision_required: 'Perlu Revisi',
                calculated: 'Dihitung',
                scheduled: 'Terjadwal',
                open: 'Terbuka',
                in_progress: 'Berjalan',
                completed: 'Selesai',
            } as Record<string, string>
        )[status] ?? status
    );
}
