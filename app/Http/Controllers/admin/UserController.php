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
            'name' => 'required|max:255',
            'email' => 'required|email',
            'nomor' => 'nullable|max:20',
            'jenis_kelamin' => 'nullable',
            'role' => 'required'
        ]);

        $user->update($validated);

        return redirect($this->returnTo(request(), route('admin.users.index')))
            ->with('success', 'User berhasil diperbarui');
    }

    /**
     * Manually verify a user's email from the admin user-management page.
     */
    public function verifyEmail(Request $request, User $user)
    {
        if ($user->hasVerifiedEmail()) {
            return redirect($this->returnTo(request(), route('admin.users.index')))
                ->with('info', 'Email user tersebut sudah terverifikasi.');
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));

            Log::info('User email manually verified by administrator.', [
                'user_id' => $user->getKey(),
                'admin_id' => $request->user()->getKey(),
            ]);

            return redirect($this->returnTo(request(), route('admin.users.index')))
                ->with('success', 'Email ' . $user->email . ' berhasil diverifikasi oleh admin.');
        }

        return redirect($this->returnTo(request(), route('admin.users.index')))
            ->with('error', 'Status verifikasi email gagal diperbarui. Silakan coba kembali.');
    }

    public function destroy(User $user)
    {
        $user->delete();

        return redirect($this->returnTo(request(), route('admin.users.index')))
            ->with('success', 'User berhasil dihapus');
    }
}