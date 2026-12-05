<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\NewsletterSubscriber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NewsletterController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $hotel = currentHotel();
        abort_unless($hotel !== null && $hotel->isPublic(), 404);

        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:120'],
            'name' => ['nullable', 'string', 'max:150'],
        ]);

        $subscriber = NewsletterSubscriber::query()
            ->where('team_id', $hotel->id)
            ->where('email', strtolower($data['email']))
            ->first();

        if ($subscriber) {
            $subscriber->update([
                'name' => $data['name'] ?? $subscriber->name,
                'subscribed_at' => $subscriber->subscribed_at ?? now(),
                'unsubscribed_at' => null,
            ]);
        } else {
            NewsletterSubscriber::create([
                'team_id' => $hotel->id,
                'email' => strtolower($data['email']),
                'name' => $data['name'] ?? null,
                'subscribed_at' => now(),
            ]);
        }

        return back()->with('status', 'newsletter-subscribed');
    }
}
