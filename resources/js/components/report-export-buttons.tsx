import { Button } from '@/components/ui/button';

const formats = [
    { value: 'csv', label: 'CSV' },
    { value: 'xlsx', label: 'Excel' },
    { value: 'pdf', label: 'PDF' },
] as const;

type Props = {
    url: (format: (typeof formats)[number]['value']) => string;
};

export default function ReportExportButtons({ url }: Props) {
    return (
        <div className="flex flex-wrap items-center gap-2">
            <span className="text-sm text-muted-foreground">Export:</span>
            {formats.map((format) => (
                <Button asChild key={format.value} size="sm" variant="outline">
                    <a href={url(format.value)}>{format.label}</a>
                </Button>
            ))}
        </div>
    );
}
