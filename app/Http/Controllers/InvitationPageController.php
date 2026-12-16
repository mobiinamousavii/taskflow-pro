<?php

namespace App\Http\Controllers;

use App\Models\workspace_invitation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvitationPageController extends Controller
{
    // مربوط به ایمیل دعوت کاربر
    public function show(string $token)
    {
        $invitation = $this->pending($token);
        if (! $invitation) {
            return view('invitations.message', ['text' => 'این دعوت نامه معتبر نیست یا منقضی شده']);
        }
        return view('invitations.show', ['invitation' => $invitation, 'token' => $token]);
    }

    public function accept(Request $request, string $token)
    {
        $invitation = $this->pending($token);

        if (! $invitation) {
            return view('invitations.message', ['text' => 'این دعوت‌نامه معتبر نیست یا منقضی شده است.']);
        }

        if (! $request->user()) {
            $request->session()->put('url.intended', route('invitations.show', $token));
            return redirect()->route('login');
        }

        if ($request->user()->email !== $invitation->email) {
            return view('invitations.message', ['text' => 'این دعوت متعلق به حساب شما نیست.']);
        }

        DB::transaction(function () use ($invitation, $request) {
            $invitation->workspace->users()->syncWithoutDetaching([
                $request->user()->id => ['role_id' => $invitation->role_id],
            ]);
            $invitation->update(['status' => 'accepted']);
        });

        // return view('invitations.message', ['text' => 'با موفقیت به ورک‌اسپیس ملحق شدید.']);
        return redirect()->route('dashboard')->with('success', 'با موفقیت به ورک‌اسپیس ملحق شدید.');
    }

    public function reject(Request $request, string $token)
    {
        $invitation = $this->pending($token);

        if (! $invitation) {
            return view('invitations.message', ['text' => 'این دعوت‌نامه معتبر نیست یا منقضی شده است.']);
        }

        if (! $request->user()) {
            $request->session()->put('url.intended', route('invitations.show', $token));
            return redirect()->route('login');
        }

        if ($request->user()->email !== $invitation->email) {
            return view('invitations.message', ['text' => 'این دعوت متعلق به حساب شما نیست.']);
        }

        $invitation->update(['status' => 'cancelled']);

        // return view('invitations.message', ['text' => 'درخواست را رد کردید.']);
        return redirect()->route('dashboard')->with('success', 'دعوت را رد کردید.');
    }

    private function pending(string $token): ?workspace_invitation
    {
        return workspace_invitation::with('workspace')
            ->where('token', $token)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->first();
    }
}
