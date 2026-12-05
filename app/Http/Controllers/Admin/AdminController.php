<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(): View
    {
        $users = User::all();
        $totalUsers = User::query()->where('role', '!=', 'superadmin')->count();
        $verifiedUsers = User::query()->where('role', '!=', 'superadmin')->where('is_verified', true)->count();
        $unverifiedUsers = User::query()->where('role', '!=', 'superadmin')->where('is_verified', false)->count();

        return view('superadmin.dashboard.superadmin', compact('users', 'totalUsers', 'verifiedUsers', 'unverifiedUsers'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')->with('success', 'Berhasil logout');
    }
}
