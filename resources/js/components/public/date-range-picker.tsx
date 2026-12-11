import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Props = {
    checkIn: string;
    checkOut: string;
    onChange: (range: { checkIn: string; checkOut: string }) => void;
    /** Dates before this day cannot be selected (defaults to today). */
    minDate?: string;
};

export function DateRangePicker({
    checkIn,
    checkOut,
    onChange,
    minDate,
}: Props) {
    const today = new Date().toISOString().slice(0, 10);
    const earliest = minDate ?? today;

    return (
        <>
            <div className="space-y-1.5">
                <Label htmlFor="check_in">Check in</Label>
                <Input
                    id="check_in"
                    type="date"
                    min={earliest}
                    value={checkIn}
                    onChange={(event) => {
                        const nextCheckIn = event.target.value;
                        onChange({
                            checkIn: nextCheckIn,
                            // Keep the stay valid when check-in moves past check-out.
                            checkOut:
                                checkOut && checkOut <= nextCheckIn
                                    ? ''
                                    : checkOut,
                        });
                    }}
                />
            </div>
            <div className="space-y-1.5">
                <Label htmlFor="check_out">Check out</Label>
                <Input
                    id="check_out"
                    type="date"
                    min={checkIn || earliest}
                    value={checkOut}
                    onChange={(event) =>
                        onChange({ checkIn, checkOut: event.target.value })
                    }
                />
            </div>
        </>
    );
}
