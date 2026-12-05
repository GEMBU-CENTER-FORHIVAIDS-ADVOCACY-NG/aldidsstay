import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';

type Item = { name: string; quantity: number; notes: string | null };
type Order = {
    id: number;
    number: string;
    statusLabel: string;
    typeLabel: string;
    table: string | null;
    guest: string | null;
    waiter: string | null;
    notes: string | null;
    createdAt: string | null;
    items: Item[];
};
type Props = { order: Order; hotel: { name: string } };

export default function KitchenTicket({ order, hotel }: Props) {
    return (
        <>
            <Head title={`Ticket ${order.number}`} />
            <style>
                {
                    '@media print { header { display: none !important; } main { max-width: none !important; padding: 0 !important; } }'
                }
            </style>
            <div className="mx-auto max-w-sm bg-white p-6 text-black print:p-0">
                <div className="mb-4 flex justify-end print:hidden">
                    <Button size="sm" onClick={() => window.print()}>
                        <Printer className="size-4" /> Print ticket
                    </Button>
                </div>
                <div className="text-center">
                    <p className="text-lg font-bold uppercase">{hotel.name}</p>
                    <p className="text-sm">Kitchen ticket</p>
                </div>
                <div className="mt-4 border-y border-dashed py-2 text-xs">
                    <div className="flex justify-between">
                        <span>Order</span>
                        <span className="font-semibold">{order.number}</span>
                    </div>
                    <div className="flex justify-between">
                        <span>Type</span>
                        <span>{order.typeLabel}</span>
                    </div>
                    <div className="flex justify-between">
                        <span>Table</span>
                        <span>{order.table ?? '—'}</span>
                    </div>
                    <div className="flex justify-between">
                        <span>Guest</span>
                        <span>{order.guest ?? '—'}</span>
                    </div>
                    <div className="flex justify-between">
                        <span>Waiter</span>
                        <span>{order.waiter ?? '—'}</span>
                    </div>
                    <div className="flex justify-between">
                        <span>Created</span>
                        <span>{order.createdAt}</span>
                    </div>
                    <div className="flex justify-between">
                        <span>Status</span>
                        <span>{order.statusLabel}</span>
                    </div>
                </div>
                <div className="mt-4 space-y-2">
                    {order.items.map((item, index) => (
                        <div
                            key={`${item.name}-${index}`}
                            className="border-b border-dashed pb-2"
                        >
                            <p className="font-semibold">
                                {item.quantity}× {item.name}
                            </p>
                            {item.notes && (
                                <p className="text-xs">{item.notes}</p>
                            )}
                        </div>
                    ))}
                </div>
                {order.notes && (
                    <div className="mt-4 border border-dashed p-2 text-xs">
                        <p className="font-semibold">Order notes</p>
                        <p>{order.notes}</p>
                    </div>
                )}
                <p className="mt-6 text-center text-xs">
                    Prepared by: ____________________
                </p>
            </div>
        </>
    );
}
