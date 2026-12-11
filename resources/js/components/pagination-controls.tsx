import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type Props = {
    links: PaginationLink[];
    from?: number | null;
    to?: number | null;
    total?: number;
    label?: string;
    ariaLabel?: string;
};

export default function PaginationControls({
    links,
    from,
    to,
    total,
    label = 'records',
    ariaLabel = 'Pagination',
}: Props) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-3">
            {total !== undefined ? (
                <p className="text-sm text-muted-foreground">
                    Showing {from ?? 0}–{to ?? 0} of {total} {label}
                </p>
            ) : (
                <span />
            )}
            {links.length > 2 ? (
                <nav aria-label={ariaLabel} className="flex flex-wrap gap-2">
                    {links.map((link, index) => {
                        const label = link.label
                            .replaceAll('&laquo;', '«')
                            .replaceAll('&raquo;', '»');

                        return (
                            <Button
                                asChild
                                key={`${link.label}-${index}`}
                                size="sm"
                                variant={link.active ? 'default' : 'outline'}
                                disabled={!link.url}
                            >
                                {link.url ? (
                                    <Link href={link.url}>{label}</Link>
                                ) : (
                                    <span>{label}</span>
                                )}
                            </Button>
                        );
                    })}
                </nav>
            ) : null}
        </div>
    );
}
