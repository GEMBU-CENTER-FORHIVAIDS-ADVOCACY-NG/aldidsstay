import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Props = {
    label: string;
    value: ReactNode;
    hint?: ReactNode;
    className?: string;
    valueClassName?: string;
};

export function StatCard({
    label,
    value,
    hint,
    className,
    valueClassName,
}: Props) {
    return (
        <div className={cn('theme-stat', className)}>
            <p className="theme-stat-label">{label}</p>
            <p className={cn('theme-stat-value', valueClassName)}>{value}</p>
            {hint ? (
                <p className="mt-1 text-xs text-muted-foreground">{hint}</p>
            ) : null}
        </div>
    );
}
