import { Form, Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { update as updateLoyalty } from '@/routes/settings/loyalty';

type Props = {
    team: { id: number; name: string; slug: string };
    rules: {
        enabled: boolean;
        earnPointsPer100: number;
        redeemValue: number;
        minRedeemPoints: number;
    };
    currency: string;
    canManage: boolean;
};

export default function LoyaltySettings({ team, rules, currency }: Props) {
    return (
        <>
            <Head title="Loyalty settings" />
            <Heading
                variant="small"
                title="Loyalty settings"
                description={`Points rules for ${team.name}. Guests earn on paid bookings and orders and redeem into their wallet at this hotel only.`}
            />
            <Form {...updateLoyalty.form(team.slug)} className="space-y-6">
                {({ errors, processing }) => (
                    <>
                        <label className="flex items-start gap-3 text-sm">
                            <input type="hidden" name="enabled" value="0" />
                            <input
                                type="checkbox"
                                name="enabled"
                                value="1"
                                defaultChecked={rules.enabled}
                                className="mt-1"
                            />
                            <span>
                                <span className="font-medium">
                                    Enable loyalty points
                                </span>
                                <span className="block text-muted-foreground">
                                    Award points on successful payments at this
                                    hotel.
                                </span>
                            </span>
                        </label>
                        <InputError message={errors.enabled} />

                        <div className="grid gap-4 md:grid-cols-3">
                            <div className="grid gap-2">
                                <Label htmlFor="earn_points_per_100">
                                    Points per ₦100 spent
                                </Label>
                                <Input
                                    id="earn_points_per_100"
                                    name="earn_points_per_100"
                                    type="number"
                                    min="0"
                                    step="1"
                                    defaultValue={rules.earnPointsPer100}
                                />
                                <InputError
                                    message={errors.earn_points_per_100}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="redeem_value">
                                    Redemption value per point ({currency})
                                </Label>
                                <Input
                                    id="redeem_value"
                                    name="redeem_value"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    defaultValue={rules.redeemValue}
                                />
                                <InputError message={errors.redeem_value} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="min_redeem_points">
                                    Minimum points to redeem
                                </Label>
                                <Input
                                    id="min_redeem_points"
                                    name="min_redeem_points"
                                    type="number"
                                    min="1"
                                    step="1"
                                    defaultValue={rules.minRedeemPoints}
                                />
                                <InputError
                                    message={errors.min_redeem_points}
                                />
                            </div>
                        </div>

                        <Button type="submit" disabled={processing}>
                            Save loyalty settings
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}
