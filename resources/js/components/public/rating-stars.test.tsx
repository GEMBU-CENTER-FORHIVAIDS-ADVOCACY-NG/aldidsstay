import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { RatingStars } from '@/components/public/rating-stars';
import { StatCard } from '@/components/stat-card';

describe('RatingStars', () => {
    it('renders five stars with the rating labelled accessibly', () => {
        const html = renderToStaticMarkup(<RatingStars rating={4} />);

        expect(html).toContain('aria-label="4 out of 5 stars"');
        expect(html.match(/<svg/g)).toHaveLength(5);
        expect(html).toContain('fill-amber-400');
    });

    it('renders no filled stars for a zero rating', () => {
        const html = renderToStaticMarkup(<RatingStars rating={0} />);

        expect(html).not.toContain('fill-amber-400');
    });
});

describe('StatCard', () => {
    it('shows its label, value and hint', () => {
        const html = renderToStaticMarkup(
            <StatCard label="Occupancy" value="82%" hint="Today" />,
        );

        expect(html).toContain('Occupancy');
        expect(html).toContain('82%');
        expect(html).toContain('Today');
    });
});
