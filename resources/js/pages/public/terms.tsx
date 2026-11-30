import { StaticPage } from '@/components/public/static-page';

export default function Terms() {
    return (
        <StaticPage
            title="Terms of service"
            eyebrow="Legal"
            description={`The terms that apply when you stay with us or use our services.`}
            sections={[
                {
                    heading: 'Bookings',
                    body: [
                        'A booking is confirmed only after you receive a confirmation reference from us. Room rates are quoted per night and exclude taxes and service charges unless stated otherwise.',
                        'Check-in is from the time shown on your booking and check-out is by the time shown on your confirmation. Requests for early check-in or late check-out are subject to availability.',
                    ],
                },
                {
                    heading: 'Cancellation and refunds',
                    body: [
                        'Cancellation policies depend on the rate you booked. Where a refund is due, we return it to the original payment method or to your hotel wallet where supported.',
                        'No-shows and late cancellations may be charged in line with the policy shown at the time of booking.',
                    ],
                },
                {
                    heading: 'Guest conduct',
                    body: [
                        'Guests are expected to respect other guests, our staff and hotel property. We may refuse service where conduct is disruptive or unsafe.',
                    ],
                },
                {
                    heading: 'Liability',
                    body: [
                        'We take reasonable care of guests and their belongings, but cannot accept responsibility for loss of personal items except where caused by our negligence.',
                    ],
                },
            ]}
        />
    );
}
