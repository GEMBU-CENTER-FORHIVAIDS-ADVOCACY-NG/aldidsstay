import { Head, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Clock3, Mail, MapPin, Phone } from 'lucide-react';
import { type FormEvent } from 'react';
import PublicLayout from '@/layouts/public/layout';
import { PageHeader } from '@/components/public/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { contact as contactRoute } from '@/routes/public';

type ContactInfo = {
    address: string | null;
    city: string | null;
    state: string | null;
    country: string | null;
    phone: string | null;
    email: string | null;
};

type Props = {
    contact: ContactInfo;
};

type FormData = {
    name: string;
    email: string;
    phone: string;
    subject: string;
    message: string;
};

export default function Contact({ contact }: Props) {
    const { hotel } = usePage().props;
    const flash = usePage().props.flash as { status?: string } | undefined;
    const form = useForm<FormData>({
        name: '',
        email: '',
        phone: '',
        subject: '',
        message: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(contactRoute(hotel!.slug).url, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    const field = (
        name: keyof FormData,
        label: string,
        options: {
            type?: string;
            required?: boolean;
            placeholder?: string;
        } = {},
    ) => (
        <div className="space-y-1.5">
            <Label htmlFor={name}>
                {label}
                {options.required ? ' *' : ''}
            </Label>
            <Input
                id={name}
                type={options.type ?? 'text'}
                required={options.required}
                placeholder={options.placeholder}
                value={form.data[name]}
                onChange={(event) => form.setData(name, event.target.value)}
                aria-invalid={Boolean(form.errors[name])}
            />
            {form.errors[name] ? (
                <p className="text-sm text-destructive">{form.errors[name]}</p>
            ) : null}
        </div>
    );

    return (
        <PublicLayout title="Contact us">
            <Head title="Contact us" />

            <div className="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:px-8">
                <PageHeader
                    eyebrow="Get in touch"
                    title="Contact us"
                    description="Questions, special requests or feedback — send us a message and we will get back to you."
                />

                <div className="mt-12 grid gap-10 lg:grid-cols-[1fr_360px]">
                    <div className="rounded-xl border bg-card p-6 shadow-sm sm:p-8">
                        {flash?.status === 'message-sent' ? (
                            <div className="mb-6 flex items-center gap-2 rounded-lg border border-green-500/30 bg-green-500/10 p-4 text-sm text-green-700 dark:text-green-300">
                                <CheckCircle2 className="h-5 w-5" />
                                Thank you — your message has been sent.
                            </div>
                        ) : null}

                        <form onSubmit={submit} className="space-y-5">
                            <div className="grid gap-5 sm:grid-cols-2">
                                {field('name', 'Full name', { required: true })}
                                {field('email', 'Email address', {
                                    type: 'email',
                                    required: true,
                                })}
                            </div>
                            <div className="grid gap-5 sm:grid-cols-2">
                                {field('phone', 'Phone number', {
                                    type: 'tel',
                                })}
                                {field('subject', 'Subject')}
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="message">Message *</Label>
                                <Textarea
                                    id="message"
                                    rows={6}
                                    required
                                    placeholder="How can we help?"
                                    value={form.data.message}
                                    onChange={(event) =>
                                        form.setData(
                                            'message',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(form.errors.message)}
                                />
                                {form.errors.message ? (
                                    <p className="text-sm text-destructive">
                                        {form.errors.message}
                                    </p>
                                ) : null}
                            </div>
                            <Button
                                type="submit"
                                size="lg"
                                disabled={form.processing}
                            >
                                Send message
                            </Button>
                        </form>
                    </div>

                    <aside className="space-y-6">
                        <div className="rounded-xl border bg-card p-6">
                            <h2 className="font-semibold">Visit us</h2>
                            <ul className="mt-4 space-y-4 text-sm">
                                {contact.address ||
                                contact.city ||
                                contact.country ? (
                                    <li className="flex gap-3">
                                        <MapPin className="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                                        <span>
                                            {[
                                                contact.address,
                                                contact.city,
                                                contact.state,
                                                contact.country,
                                            ]
                                                .filter(Boolean)
                                                .join(', ')}
                                        </span>
                                    </li>
                                ) : null}
                                {contact.phone ? (
                                    <li className="flex gap-3">
                                        <Phone className="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                                        <a
                                            href={`tel:${contact.phone}`}
                                            className="hover:underline"
                                        >
                                            {contact.phone}
                                        </a>
                                    </li>
                                ) : null}
                                {contact.email ? (
                                    <li className="flex gap-3">
                                        <Mail className="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                                        <a
                                            href={`mailto:${contact.email}`}
                                            className="hover:underline"
                                        >
                                            {contact.email}
                                        </a>
                                    </li>
                                ) : null}
                                <li className="flex gap-3">
                                    <Clock3 className="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                                    <span>
                                        Check-in {hotel?.checkInTime} ·
                                        Check-out {hotel?.checkOutTime}
                                    </span>
                                </li>
                            </ul>
                        </div>
                        <div className="overflow-hidden rounded-xl border bg-muted">
                            {[
                                contact.address,
                                contact.city,
                                contact.country,
                            ].filter(Boolean).length > 0 ? (
                                <iframe
                                    title={`Map showing ${hotel?.name ?? 'the hotel'}`}
                                    src={`https://maps.google.com/maps?q=${encodeURIComponent(
                                        [
                                            contact.address,
                                            contact.city,
                                            contact.state,
                                            contact.country,
                                        ]
                                            .filter(Boolean)
                                            .join(', '),
                                    )}&output=embed`}
                                    className="aspect-[4/3] w-full"
                                    loading="lazy"
                                />
                            ) : (
                                <div className="flex aspect-[4/3] flex-col items-center justify-center gap-2 text-center text-muted-foreground">
                                    <MapPin className="h-8 w-8" />
                                    <p className="px-6 text-sm">
                                        Map coming soon
                                    </p>
                                </div>
                            )}
                        </div>
                    </aside>
                </div>
            </div>
        </PublicLayout>
    );
}
