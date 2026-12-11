import { Head, usePage } from '@inertiajs/react';
import { Image as ImageIcon } from 'lucide-react';
import PublicLayout from '@/layouts/public/layout';
import { EmptyState } from '@/components/public/empty-state';
import { PageHeader } from '@/components/public/page-header';
import PaginationControls from '@/components/pagination-controls';
import type { HotelImage } from '@/types';
import type { Paginator } from '@/types/wallets';

type Props = {
    images: Paginator<HotelImage>;
};

export default function Gallery({ images }: Props) {
    const { hotel } = usePage().props;

    return (
        <PublicLayout title="Gallery">
            <Head title="Gallery" />

            <div className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
                <PageHeader
                    eyebrow="Take a look"
                    title="Gallery"
                    description={`A glimpse of life at ${hotel?.name ?? 'our hotel'}.`}
                />

                {images.data.length ? (
                    <div className="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {images.data.map((image, index) => (
                            <figure
                                key={image.id}
                                className={`overflow-hidden rounded-xl bg-muted ${
                                    index === 0
                                        ? 'sm:col-span-2 sm:row-span-2'
                                        : ''
                                }`}
                            >
                                <img
                                    src={image.url}
                                    alt={
                                        image.caption ??
                                        `${hotel?.name} gallery image`
                                    }
                                    loading="lazy"
                                    className="h-full min-h-48 w-full object-cover"
                                />
                                {image.caption ? (
                                    <figcaption className="bg-card px-4 py-2 text-sm text-muted-foreground">
                                        {image.caption}
                                    </figcaption>
                                ) : null}
                            </figure>
                        ))}
                    </div>
                ) : (
                    <div className="mt-12">
                        <EmptyState
                            title="No photos yet"
                            description="We are getting our gallery ready. Please check back soon."
                        />
                    </div>
                )}

                <div className="mt-8">
                    <PaginationControls
                        links={images.links}
                        from={images.from}
                        to={images.to}
                        total={images.total}
                        label="photos"
                    />
                </div>

                <p className="mt-12 flex items-center justify-center gap-2 text-sm text-muted-foreground">
                    <ImageIcon className="h-4 w-4" /> Photos from {hotel?.name}
                </p>
            </div>
        </PublicLayout>
    );
}
