import { StaticPage } from '@/components/public/static-page';

export default function Privacy() {
    return (
        <StaticPage
            title="Privacy policy"
            eyebrow="Legal"
            description="How we collect, use and protect your personal information."
            sections={[
                {
                    heading: 'What we collect',
                    body: [
                        'We collect the details you give us when booking, checking in or contacting us — such as your name, phone number, email address, identification details and stay preferences.',
                        'Payment details are handled by our payment providers. Card numbers are never stored on our servers.',
                    ],
                },
                {
                    heading: 'How we use it',
                    body: [
                        'We use your information to manage your booking, provide services during your stay, send confirmations and respond to your requests.',
                        'With your permission, we may send occasional offers. You can opt out at any time.',
                    ],
                },
                {
                    heading: 'Sharing',
                    body: [
                        'We share information only with service providers who help us operate the hotel (payments, email delivery) and where required by law. We do not sell your personal data.',
                    ],
                },
                {
                    heading: 'Your choices',
                    body: [
                        'You may request access to, correction of, or deletion of your personal information by contacting us using the details on our contact page.',
                    ],
                },
            ]}
        />
    );
}
