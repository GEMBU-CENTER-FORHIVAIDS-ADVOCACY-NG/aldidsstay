type Props = {
    title: string;
    description?: string;
    eyebrow?: string;
};

export function PageHeader({ title, description, eyebrow }: Props) {
    return (
        <div className="mx-auto max-w-2xl text-center">
            {eyebrow ? (
                <p className="mb-2 text-sm font-semibold tracking-widest text-primary uppercase">
                    {eyebrow}
                </p>
            ) : null}
            <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">
                {title}
            </h1>
            {description ? (
                <p className="mt-4 text-muted-foreground">{description}</p>
            ) : null}
        </div>
    );
}
