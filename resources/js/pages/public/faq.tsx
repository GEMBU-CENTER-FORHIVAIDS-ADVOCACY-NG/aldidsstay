import { StaticPage } from '@/components/public/static-page';

export default function Faq() {
    return (
        <StaticPage
            title="Frequently asked questions"
            eyebrow="Help"
            description="Quick answers about stays, dining, payments and your account."
            sections={[
                {
                    heading: 'How do I book a room?',
                    body: [
                        'Browse our rooms, choose your dates and complete the booking form. You will receive a confirmation reference once the booking is confirmed.',
                    ],
                },
                {
                    heading: 'Can I pay at the hotel?',
                    body: [
                        'Yes. Choose pay at the hotel at checkout where available. You can also pay online with a card or use your hotel wallet balance.',
                    ],
                },
                {
                    heading: 'Do you offer room service?',
                    body: [
                        'Room service is available during kitchen hours. Browse the menu and place an order from your account, or ask reception to order on your behalf.',
                    ],
                },
                {
                    heading: 'Can I cancel or change my booking?',
                    body: [
                        'Open “My bookings” in your account to cancel where the rate allows it. For date changes, contact us and we will help with availability and any rate difference.',
                    ],
                },
                {
                    heading: 'How do I fund my wallet?',
                    body: [
                        'Use the “Fund wallet” page in your account to top up online, or ask reception to add a cash or transfer deposit at the front desk.',
                    ],
                },
            ]}
        />
    );
}
