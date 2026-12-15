<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every user's own profile: details, password, "Reduce motion" and the last 10 sign-ins.
 */
class ProfileController extends Controller
{
    public function show(): View
    {
        $user = $this->user()->load(['role', 'department', 'designation', 'manager']);

        return view('profile.show', [
            'user' => $user,
            'logins' => $user->loginHistories()->latest('logged_in_at')->limit(10)->get(),
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $user = $this->user();
        $data = $request->safe()->except('photo');
        $data['reduce_motion'] = $request->boolean('reduce_motion');

        if ($request->hasFile('photo')) {
            if ($user->photo_path) {
                Storage::disk('local')->delete($user->photo_path);
            }
            $data['photo_path'] = $request->file('photo')->store('photos', 'local');
        }

        $user->update($data);

        return $this->done('profile.show', 'Profile updated');
    }

    public function password(ChangePasswordRequest $request): RedirectResponse
    {
        abort_unless($this->user()->canSetPasswords(), 403);

        $this->user()->forceFill([
            'password' => $request->validated('password'),
            'must_change_password' => false,
        ])->save();

        return $this->done('profile.show', 'Password changed');
    }

    /**
     * Staff photos live on the private disk and are streamed to signed-in staff only.
     */
    public function photo(User $user): Response
    {
        abort_if($user->photo_path === null || ! Storage::disk('local')->exists($user->photo_path), 404);

        return response(Storage::disk('local')->get($user->photo_path), 200, [
            'Content-Type' => Storage::disk('local')->mimeType($user->photo_path) ?: 'image/jpeg',
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
