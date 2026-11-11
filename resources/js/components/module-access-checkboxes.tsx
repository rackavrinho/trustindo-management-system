import InputError from '@/components/input-error';

export type ModuleAccessOption = {
    key: string;
    label: string;
    description: string;
    available: boolean;
};

export function ModuleAccessCheckboxes({
    modules,
    selected,
    configured = true,
    disabled = false,
    onChange,
    error,
}: {
    modules: ModuleAccessOption[];
    selected: string[];
    configured?: boolean;
    disabled?: boolean;
    onChange: (modules: string[]) => void;
    error?: string;
}) {
    return (
        <fieldset className="space-y-3">
            <div>
                <legend className="label">Hak Akses Modul</legend>
                <p className="mt-1 text-xs text-muted-foreground">
                    Checklist hanya membatasi permission yang dimiliki melalui
                    Role. Checklist tidak memberikan permission baru. Modul yang
                    belum tersedia tetap mengikuti authorization existing.
                </p>
                {!configured && (
                    <p className="mt-1 text-xs text-amber-700 dark:text-amber-300">
                        Status: Mengikuti Role. Pilihan di bawah hanya informasi
                        awal sampai pembatas modul diaktifkan secara eksplisit.
                    </p>
                )}
                {configured && selected.length === 0 && (
                    <p className="mt-2 rounded-md border border-amber-500/40 bg-amber-50 p-3 text-xs text-amber-900 dark:bg-amber-950/30 dark:text-amber-200">
                        Tidak ada modul yang diizinkan. Ketiga modul yang
                        dikontrol akan ditolak, meskipun Role memiliki
                        permission.
                    </p>
                )}
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
                {modules.map((module) => (
                    <label
                        key={module.key}
                        className={`flex items-start gap-3 rounded-lg border border-border p-3 text-sm ${
                            module.available && !disabled
                                ? 'cursor-pointer'
                                : 'cursor-not-allowed opacity-60'
                        }`}
                    >
                        <input
                            type="checkbox"
                            className="mt-0.5 accent-blue-900"
                            checked={selected.includes(module.key)}
                            disabled={!module.available || disabled}
                            onChange={(event) =>
                                onChange(
                                    event.target.checked
                                        ? [...selected, module.key]
                                        : selected.filter(
                                              (key) => key !== module.key,
                                          ),
                                )
                            }
                        />
                        <span className="min-w-0">
                            <span className="block font-medium text-foreground">
                                {module.label}
                            </span>
                            <span className="mt-0.5 block text-xs text-muted-foreground">
                                {module.description}
                            </span>
                        </span>
                    </label>
                ))}
            </div>
            <InputError message={error} />
        </fieldset>
    );
}
