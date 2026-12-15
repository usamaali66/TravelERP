<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Forced password change after an administrator reset (must_change_password).
 */
class PasswordController extends Controller
{
    public function edit(): View|RedirectResponse
    {
        if (! $this->user()->must_change_password || ! $this->user()->canSetPasswords()) {
            return redirect()->route('profile.show');
        }

        return view('auth.password');
    }

    public function update(ChangePasswordRequest $request): RedirectResponse
    {
        abort_unless($this->user()->canSetPasswords(), 403);

        $this->user()->forceFill([
            'password' => $request->validated('password'),
            'must_change_password' => false,
        ])->save();

        return $this->done('dashboard', 'Password changed');
    }
}
