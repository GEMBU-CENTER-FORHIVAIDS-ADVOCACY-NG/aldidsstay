<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ContactMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ContactMessageController extends Controller
{
    public function index(string $currentTeam, Request $request): Response
    {
        Gate::authorize('viewAny', ContactMessage::class);

        $messages = ContactMessage::query()
            ->when($request->boolean('unread'), fn ($query) => $query->where('is_read', false))
            ->when($request->string('q')->toString(), function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('subject', 'like', '%'.$search.'%')
                        ->orWhere('message', 'like', '%'.$search.'%');
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (ContactMessage $message) => [
                'id' => $message->id,
                'name' => $message->name,
                'email' => $message->email,
                'phone' => $message->phone,
                'subject' => $message->subject,
                'message' => $message->message,
                'isRead' => (bool) $message->is_read,
                'repliedAt' => $message->replied_at?->toDayDateTimeString(),
                'createdAt' => $message->created_at?->toDayDateTimeString(),
            ]);

        return Inertia::render('admin/contact-messages/index', [
            'messages' => $messages,
            'filters' => [
                'q' => $request->string('q')->toString(),
                'unread' => $request->boolean('unread'),
            ],
        ]);
    }

    public function update(Request $request, string $currentTeam, string $message): RedirectResponse
    {
        $model = ContactMessage::query()->findOrFail($message);
        Gate::authorize('update', $model);

        $data = $request->validate([
            'is_read' => ['required', 'boolean'],
            'replied' => ['nullable', 'boolean'],
        ]);

        $changes = ['is_read' => $data['is_read']];

        if (($data['replied'] ?? false) && $model->replied_at === null) {
            $changes['replied_at'] = now();
        }

        $model->update($changes);

        AuditLog::create([
            'team_id' => $model->team_id,
            'user_id' => $request->user()?->id,
            'action' => 'contact_message.updated',
            'description' => 'Updated contact message from '.$model->name.'.',
            'meta' => ['contact_message_id' => $model->id],
            'ip' => $request->ip(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Message updated.')]);

        return back();
    }

    public function destroy(Request $request, string $currentTeam, string $message): RedirectResponse
    {
        $model = ContactMessage::query()->findOrFail($message);
        Gate::authorize('delete', $model);

        AuditLog::create([
            'team_id' => $model->team_id,
            'user_id' => $request->user()?->id,
            'action' => 'contact_message.deleted',
            'description' => 'Deleted contact message from '.$model->name.'.',
            'meta' => ['contact_message_id' => $model->id],
            'ip' => $request->ip(),
        ]);

        $model->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Message deleted.')]);

        return back();
    }
}
