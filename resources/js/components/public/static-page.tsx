import { Head, usePage } from '@inertiajs/react';
import PublicLayout from '@/layouts/public/layout';
import { PageHeader } from '@/components/public/page-header';

export type StaticSection = {
    heading: string;
    body: string[];
};

type Props = {
    title: string;
    eyebrow?: string;
    description?: string;
    sections: StaticSection[];
};

export function StaticPage({ title, eyebrow, description, sections }: Props) {
    const { hotel } = usePage().props;

    return (
        <PublicLayout title={title} description={description}>
            <Head title={title} />

            <div className="mx-auto max-w-3xl px-4 py-16 sm:px-6 lg:px-8">
                <PageHeader
                    title={title}
                    eyebrow={eyebrow}
                    description={description}
                />

                <div className="mt-12 space-y-10">
                    {sections.map((section) => (
                        <section key={section.heading}>
                            <h2 className="text-xl font-semibold">
                                {section.heading}
                            </h2>
                            <div className="mt-3 space-y-3 text-sm leading-relaxed text-muted-foreground">
                                {section.body.map((paragraph) => (
                                    <p key={paragraph}>{paragraph}</p>
                                ))}
                            </div>
                        </section>
                    ))}
                </div>

                <p className="mt-16 border-t pt-6 text-xs text-muted-foreground">
                    Last updated {new Date().getFullYear()} · {hotel?.name}
                </p>
            </div>
        </PublicLayout>
    );
}
