<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\PortalNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

/**
 * The bell and the notification list. Users only ever see their own notifications.
 */
class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $user = $this->user();
        $kind = (string) $request->query('kind', '');
        $state = (string) $request->query('state', '');

        $query = $user->notifications();

        if (array_key_exists($kind, PortalNotification::KINDS)) {
            $query->where('data', 'like', '%"kind":"'.$kind.'"%');
        }
        if ($state === 'unread') {
            $query->whereNull('read_at');
        } elseif ($state === 'read') {
            $query->whereNotNull('read_at');
        }

        return view('notifications.index', [
            'notifications' => $query->paginate($this->perPage($request)),
            'kinds' => array_map(fn (array $kind): string => $kind[0], PortalNotification::KINDS),
            'unread' => $user->unreadNotifications()->count(),
        ]);
    }

    /**
     * Polled every 60 seconds by the bell.
     */
    public function feed(): JsonResponse
    {
        $user = $this->user();

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'html' => view('partials.notification-items', ['notifications' => $user->notifications()->limit(10)->get()])->render(),
            'alerts' => $this->alerts($user),
        ]);
    }

    /**
     * The unread prominent notifications (payments added), for the pop-up, the sound and the desktop alert.
     *
     * @return list<array{id: string, title: string, message: string, url: string, age: int}>
     */
    private function alerts(User $user): array
    {
        return $user->unreadNotifications()
            ->where('data', 'like', '%"priority":true%')
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (DatabaseNotification $item): array => [
                'id' => $item->id,
                'title' => (string) ($item->data['title'] ?? 'Notification'),
                'message' => (string) ($item->data['message'] ?? ''),
                'url' => route('notifications.open', $item->id),
                'age' => (int) $item->created_at->diffInSeconds(now(), true),
            ])
            ->values()
            ->all();
    }

    /**
     * Marks the notification read and opens the record it is about.
     */
    public function open(string $notification): RedirectResponse
    {
        $item = $this->user()->notifications()->findOrFail($notification);
        $item->markAsRead();

        $url = (string) ($item->data['url'] ?? '');

        // Only follow links into this application.
        return redirect()->to($url !== '' && str_starts_with($url, url('/')) ? $url : route('notifications.index'));
    }

    public function read(string $notification): RedirectResponse
    {
        $this->user()->notifications()->findOrFail($notification)->markAsRead();

        return back();
    }

    public function readAll(): RedirectResponse
    {
        $this->user()->unreadNotifications->markAsRead();

        return back()->with('toast', ['type' => 'success', 'message' => 'All notifications marked as read']);
    }
}
