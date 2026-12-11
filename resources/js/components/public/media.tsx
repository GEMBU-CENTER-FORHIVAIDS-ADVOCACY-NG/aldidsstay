import { ImageOff } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Props = {
    src: string | null | undefined;
    alt: string;
    className?: string;
    imgClassName?: string;
    /** Rounded "arch" silhouette used in the editorial sections. */
    arch?: boolean;
    priority?: boolean;
    fallback?: ReactNode;
    children?: ReactNode;
};

/**
 * Image wrapper with a soft placeholder while loading and an elegant
 * fallback when a hotel has not uploaded photography for a slot yet.
 */
export function Media({
    src,
    alt,
    className,
    imgClassName,
    arch = false,
    priority = false,
    fallback,
    children,
}: Props) {
    const [loaded, setLoaded] = useState(false);

    return (
        <div
            className={cn(
                'relative overflow-hidden bg-muted',
                arch && 'rounded-t-[999px] rounded-b-3xl',
                className,
            )}
        >
            {src ? (
                <>
                    <div
                        aria-hidden
                        className={cn(
                            'absolute inset-0 bg-gradient-to-br from-secondary via-muted to-accent transition-opacity duration-700',
                            loaded ? 'opacity-0' : 'animate-pulse opacity-100',
                        )}
                    />
                    <img
                        src={src}
                        alt={alt}
                        loading={priority ? 'eager' : 'lazy'}
                        onLoad={() => setLoaded(true)}
                        className={cn(
                            'relative h-full w-full object-cover transition duration-700',
                            loaded ? 'opacity-100' : 'opacity-0',
                            imgClassName,
                        )}
                    />
                </>
            ) : (
                (fallback ?? (
                    <div className="flex h-full min-h-48 w-full flex-col items-center justify-center gap-2 text-muted-foreground/50">
                        <ImageOff className="h-8 w-8" />
                        <span className="text-xs tracking-wide uppercase">
                            {alt}
                        </span>
                    </div>
                ))
            )}
            {children}
        </div>
    );
}
