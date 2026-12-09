<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class UserController extends Controller
{
    public function index()
    {
        $users = User::latest()->paginate(10);

        return view('admin.users.index', compact('users'));
    }

    public function edit(User $user)
    {
        return view('admin.users.edit', compact('user'));
    }

    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,' . $user->id,
            'nomor' => 'nullable|max:20',
            'jenis_kelamin' => 'nullable',
            'role' => 'required|in:user,admin',
        ]);

        $emailChanged = strtolower(trim($validated['email'])) !== strtolower($user->email);
        $user->update($validated);

        if ($emailChanged) {
            $user->forceFill(['email_verified_at' => null])->save();
            try {
                $user->sendEmailVerificationNotification();
            } catch (\Throwable $e) {
                Log::warning('Verification email could not be sent after admin changed a user email.', [
                    'user_id' => $user->getKey(),
                    'admin_id' => $request->user()->getKey(),
                    'exception_class' => get_class($e),
                ]);
            }
        }

        return redirect()
            ->route('admin.users.index')
            ->with('success', $emailChanged
                ? 'Data user diperbarui. Email baru perlu diverifikasi kembali.'
                : 'User berhasil diperbarui');
    }

    /**
     * Manually verify a user's email from the admin user-management page.
     */
    public function verifyEmail(Request $request, User $user)
    {
        if ($user->hasVerifiedEmail()) {
            return redirect()->route('admin.users.index')
                ->with('info', 'Email user tersebut sudah terverifikasi.');
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));

            Log::info('User email manually verified by administrator.', [
                'user_id' => $user->getKey(),
                'admin_id' => $request->user()->getKey(),
            ]);
        }

        return redirect()->route('admin.users.index')
            ->with('success', 'Email ' . $user->email . ' berhasil diverifikasi oleh admin.');
    }

    public function destroy(User $user)
    {
        if ($requestUser = request()->user()) {
            abort_if($requestUser->is($user), 403, 'Admin tidak dapat menghapus akun sendiri.');
        }

        $user->delete();

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'User berhasil dihapus');
    }
}
