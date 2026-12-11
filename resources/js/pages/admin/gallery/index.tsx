import { Form, Head, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import PaginationControls from '@/components/pagination-controls';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCurrentTeamSlug } from '@/hooks/use-current-team-slug';
import type { Paginator } from '@/types/wallets';

type Image = {
    id: number;
    url: string;
    caption: string | null;
    sortOrder: number;
};

type Props = {
    images: Paginator<Image>;
};

export default function GalleryIndex({ images }: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Gallery" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Gallery"
                    description="Photos shown on this hotel's public gallery page."
                />

                <div className="theme-card p-4">
                    <h2 className="mb-3 font-medium">Add photo</h2>
                    <Form
                        method="post"
                        action={`/${slug}/gallery`}
                        encType="multipart/form-data"
                        className="flex flex-wrap items-end gap-3"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="image">Image</Label>
                                    <Input
                                        id="image"
                                        name="image"
                                        type="file"
                                        accept="image/*"
                                        required
                                    />
                                    {errors.image && (
                                        <p className="text-sm text-destructive">
                                            {errors.image}
                                        </p>
                                    )}
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="caption">Caption</Label>
                                    <Input
                                        id="caption"
                                        name="caption"
                                        maxLength={150}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="sort_order">Order</Label>
                                    <Input
                                        id="sort_order"
                                        name="sort_order"
                                        type="number"
                                        min="0"
                                        defaultValue="0"
                                        className="w-24"
                                    />
                                </div>
                                <Button type="submit" disabled={processing}>
                                    Add photo
                                </Button>
                            </>
                        )}
                    </Form>
                </div>

                {images.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No gallery photos yet.
                    </p>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {images.data.map((image) => (
                            <div
                                key={image.id}
                                className="theme-card overflow-hidden"
                            >
                                <img
                                    src={image.url}
                                    alt={image.caption ?? 'Gallery photo'}
                                    loading="lazy"
                                    className="h-44 w-full object-cover"
                                />
                                <div className="space-y-2 p-3">
                                    <Form
                                        method="put"
                                        action={`/${slug}/gallery/${image.id}`}
                                        encType="multipart/form-data"
                                        className="flex flex-wrap items-end gap-2"
                                    >
                                        {({ processing }) => (
                                            <>
                                                <div className="min-w-32 flex-1">
                                                    <Label
                                                        htmlFor={`caption-${image.id}`}
                                                    >
                                                        Caption
                                                    </Label>
                                                    <Input
                                                        id={`caption-${image.id}`}
                                                        name="caption"
                                                        defaultValue={
                                                            image.caption ?? ''
                                                        }
                                                        maxLength={150}
                                                    />
                                                </div>
                                                <div>
                                                    <Label
                                                        htmlFor={`sort-${image.id}`}
                                                    >
                                                        Order
                                                    </Label>
                                                    <Input
                                                        id={`sort-${image.id}`}
                                                        name="sort_order"
                                                        type="number"
                                                        min="0"
                                                        defaultValue={
                                                            image.sortOrder
                                                        }
                                                        className="w-20"
                                                    />
                                                </div>
                                                <Button
                                                    type="submit"
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={processing}
                                                >
                                                    Save
                                                </Button>
                                            </>
                                        )}
                                    </Form>
                                    <Button
                                        size="sm"
                                        variant="destructive"
                                        onClick={() => {
                                            if (
                                                window.confirm(
                                                    'Delete this photo from the gallery?',
                                                )
                                            ) {
                                                router.delete(
                                                    `/${slug}/gallery/${image.id}`,
                                                );
                                            }
                                        }}
                                    >
                                        Delete
                                    </Button>
                                </div>
                            </div>
                        ))}
                    </div>
                )}

                <PaginationControls
                    links={images.links}
                    from={images.from}
                    to={images.to}
                    total={images.total}
                    label="photos"
                />
            </div>
        </>
    );
}

GalleryIndex.layout = { breadcrumbs: [{ title: 'Gallery' }] };
