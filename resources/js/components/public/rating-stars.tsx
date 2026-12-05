import { Star } from 'lucide-react';

type Props = {
    rating: number;
    size?: number;
};

export function RatingStars({ rating, size = 16 }: Props) {
    return (
        <div
            className="flex items-center gap-0.5"
            aria-label={`${rating} out of 5 stars`}
        >
            {Array.from({ length: 5 }, (_, index) => (
                <Star
                    key={index}
                    size={size}
                    className={
                        index < rating
                            ? 'fill-amber-400 text-amber-400'
                            : 'fill-muted text-muted-foreground/30'
                    }
                />
            ))}
        </div>
    );
}
