<?php

namespace App\Http\Controllers;

use App\Http\Requests\Workspace_InvitationRequest;
use App\Http\Resources\WorkspaceInvitationResource;
use App\Mail\WorkspaceInvitationMail;
use Illuminate\Http\Request;
use App\Models\workspace;
use App\Models\workspace_invitation;
use App\Models\Role;
use App\Models\User;
use App\Notifications\WorkspaceInvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class Workspace_InvitationController extends Controller
{
    public function store(Workspace_InvitationRequest $request, Workspace $workspace)
    {
        $this->authorize('addmember', $workspace);

        $validated = $request->validated();
        // dd('STORE REACHED' , $validated);

        $userexists = $workspace->users()->where('email', $validated['email'])->exists();
        if ($userexists) {
            return response()->json([
                'status' => 'error',
                'message' => 'این کاربر هم اکنون عضو ورک اسپیس است',
            ]);
        }

        $existinvitation = $workspace->invitations()
            ->where('email', $validated['email'])
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->exists();

        if ($existinvitation) {
            return response()->json([
                'status' => 'error',
                'message' => 'یک دعوت نامه قبلا برای این ایمیل ارسال شده',
            ], 422);
        }

        try {
            $invitation = DB::transaction(function () use ($request, $validated, $workspace) {
                $token = Str::random(40);

                $invite = workspace_invitation::create([
                    'workspace_id' => $workspace->id,
                    'email' => $validated['email'],
                    'role_id' => $validated['role_id'],
                    'token' => $token,
                    'status' => 'pending',
                    'expires_at' => now()->addHours(72),
                ]);
                // برای تست
                // throw new \Exception('test rollback');

                // DB::afterCommit یه قالب ثبت کال بکه  که به تراکنش درحال اجرا میگه
                // وقتی این تراکنش با موفقیت کامیت شد این تابع رو اجرا کن
                DB::afterCommit(function () use ($invite, $validated) {
                    Log::info('AFTER_COMMIT_HIT', [
                        'invite_id' => $invite->id,
                        'email' => $validated['email']
                    ]);
                    $user = User::where('email', $validated['email'])->first();
                    if ($user) {
                        $user->notify(new WorkspaceInvitationNotification($invite));
                    } else {
                        Mail::to($invite->email)->queue(new WorkspaceInvitationMail($invite));
                    }
                });

                return $invite;
            });

            return response()->json([
                'status' => 'success',
                'message' => 'دعوت نامه با موفقیت ایجاد و به صف ارسال شد',
                'data' => new WorkspaceInvitationResource($invitation),
            ]);
        } catch (\Throwable $e) {
            Log::error('Workspace invitation failed', [
                'workspace_id' => $workspace->id,
                'email' => $validated['email'] ?? $request->email,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'خطایی در ثبت و ارسال دعوت‌نامه رخ داد. لطفاً دوباره تلاش کنید.',
            ], 500);
        }
    }

    public function accept(Request $request, $token)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => 'لطفا ابتدا وارد حساب شوید',
            ], 401);
        }

        return DB::transaction(function () use ($token, $user) {
            // قفل کردن رکورد دعوت‌نامه برای جلوگیری از پذیرش هم‌زمان با یک توکن
            // وقتی توکن اصلا تو دیتابیس نباشه اکسپت شده یا کنسل شده این ارورو میده
            $invitation = workspace_invitation::where('token', $token)
                ->lockForUpdate()
                ->first();

            if (!$invitation || $invitation->status !== 'pending') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'دعوت‌نامه نامعتبر است یا قبلاً استفاده شده است.'
                ], 422);
            }

            // بررسی انقضای تاریخ دعوت‌نامه
            // greaterThan($invitation->expires_at) با این دستور
            // چک میکنیم که زمان الان از تاریخ انقضا گذشته یا نه
            if (now()->greaterThan($invitation->expires_at)) {
                $invitation->update(['status' => 'expired']);
                return response()->json([
                    'status' => 'error',
                    'message' => 'تاریخ انقضای این دعوت‌نامه به پایان رسیده است.'
                ], 422);
            }

            // بررسی تطابق ایمیل کاربر لاگین‌شده با ایمیل تو دعوت‌نامه
            if ($user->email !== $invitation->email) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'این دعوت‌نامه متعلق به حساب کاربری شما نیست.'
                ], 422);
            }

            $workspace = $invitation->workspace;

            if (!$workspace->users()->where('user_id', $user->id)->exists()) {
                $workspace->users()->attach($user->id, [
                    'role_id' => $invitation->role_id,
                ]);
            }

            // تغییر وضعیت دعوت‌نامه به accepted
            $invitation->update(['status' => 'accepted']);

            return response()->json([
                'status' => 'success',
                'message' => 'با موفقیت به ورک‌اسپیس ملحق شدید.'
            ]);
        });
    }

    public function show(Request $request, string $token)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => 'لطفا ابتدا وارد حساب شوید',
            ], 401);
        }
        $invitation = workspace_invitation::with('workspace')
            ->where('token', $token)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->first();

        if (! $invitation || $request->user()->email !== $invitation->email) {
            return response()->json([
                'status' => 'error',
                'message' => 'دعوت‌نامه معتبر نیست.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'workspace' => $invitation->workspace->only(['id', 'name']),
                'expires_at' => $invitation->expires_at,
            ],
        ]);
    }

    public function reject(Request $request, string $token)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => 'لطفا ابتدا وارد حساب شوید',
            ], 401);
        }

        $invitation = workspace_invitation::where('token', $token)
            ->where('status', 'pending')
            ->first();

        if (! $invitation || $request->user()->email !== $invitation->email) {
            return response()->json([
                'status' => 'error',
                'message' => 'دعوت‌نامه معتبر نیست.',
            ], 404);
        }

        $invitation->update(['status' => 'cancelled']);

        return response()->json([
            'status' => 'success',
            'message' => 'دعوت را رد کردید.',
        ]);
    }

    // وقتی دعوت رو حالت پندینگ قبل از اکسپت شدنه میشه لغوش کرد
    public function destroy(Request $request, workspace $workspace, workspace_invitation $invitation)
    {
        $this->authorize('addmember', $workspace);
        //  بررسی اینکه آیا دعوت‌نامه هنوز معلقه یا  نه
        if ($invitation->status !== 'pending') {
            return response()->json([
                'status' => 'error',
                'message' => 'فقط دعوت‌نامه‌های معلق قابل لغو هستند.'
            ],422);
        }

        // تغییر وضعیت به cancelled یا حذف کامل رکورد
        $invitation->update(['status' => 'cancelled']);
        // $invitation->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'دعوت‌نامه با موفقیت لغو شد.'
        ]);
    }
}
