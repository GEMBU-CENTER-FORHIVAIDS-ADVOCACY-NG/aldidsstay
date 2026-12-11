import { Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';

type Props = { url: string };

export default function ReportPrintButton({ url }: Props) {
    return (
        <Button asChild size="sm" variant="outline">
            <a href={url} target="_blank" rel="noopener noreferrer">
                <Printer className="size-4" />
                Print report
            </a>
        </Button>
    );
}
