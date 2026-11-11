import { Filter, RotateCcw, Search } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';

export function FilterSheet({
    title,
    description,
    children,
    onApply,
    onReset,
}: {
    title: string;
    description: string;
    children: ReactNode;
    onApply: (event: FormEvent<HTMLFormElement>) => void;
    onReset: () => void;
}) {
    const [open, setOpen] = useState(false);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        onApply(event);
        setOpen(false);
    };

    const reset = () => {
        onReset();
        setOpen(false);
    };

    return (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetTrigger asChild>
                <Button type="button" variant="outline">
                    <Filter aria-hidden="true" className="mr-2 size-4" />
                    Filter
                </Button>
            </SheetTrigger>
            <SheetContent className="w-full gap-0 p-0 sm:max-w-md">
                <form
                    onSubmit={submit}
                    className="flex min-h-0 flex-1 flex-col"
                >
                    <SheetHeader className="border-b border-divider text-left">
                        <SheetTitle>{title}</SheetTitle>
                        <SheetDescription>{description}</SheetDescription>
                    </SheetHeader>
                    <div className="min-h-0 flex-1 space-y-4 overflow-y-auto p-4">
                        {children}
                    </div>
                    <SheetFooter className="border-t border-divider sm:flex-col">
                        <Button type="button" variant="outline" onClick={reset}>
                            <RotateCcw
                                aria-hidden="true"
                                className="mr-2 size-4"
                            />
                            Reset
                        </Button>
                        <Button type="submit">
                            <Search
                                aria-hidden="true"
                                className="mr-2 size-4"
                            />
                            Terapkan Filter
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>
    );
}
