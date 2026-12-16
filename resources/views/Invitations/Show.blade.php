<div class="invite-page" dir="rtl">
    <style>
        .invite-page {
            min-height: 75vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            font-family: Vazirmatn, system-ui, -apple-system, sans-serif;
            background: #f8fafc;
        }

        .invite-card {
            width: 100%;
            max-width: 460px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            padding: 32px 28px;
            box-shadow: 0 12px 30px -12px rgba(15, 23, 42, 0.12);
            text-align: center;
        }

        .invite-badge {
            display: inline-block;
            background: #eff6ff;
            color: #2563eb;
            font-size: 13px;
            font-weight: 600;
            padding: 6px 14px;
            border-radius: 999px;
            margin-bottom: 16px;
        }

        .invite-title {
            margin: 0 0 10px;
            font-size: 20px;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.5;
        }

        .invite-subtitle {
            margin: 0 0 24px;
            font-size: 14px;
            color: #64748b;
            line-height: 1.7;
        }

        .invite-email-box {
            background: #f8fafc;
            border: 1px dashed #cbd5e1;
            border-radius: 12px;
            padding: 10px 14px;
            font-size: 13px;
            color: #334155;
            margin-bottom: 24px;
        }

        .invite-actions {
            display: flex;
            gap: 12px;
            justify-content: center;
        }

        .invite-actions form {
            flex: 1;
            margin: 0;
        }

        .btn-accept,
        .btn-reject {
            width: 100%;
            padding: 12px 18px;
            border-radius: 11px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
            font-family: inherit;
        }

        .btn-accept {
            background: #16a34a;
            color: #ffffff;
            border: none;
        }

        .btn-accept:hover {
            background: #15803d;
            transform: translateY(-1px);
        }

        .btn-reject {
            background: #ffffff;
            color: #dc2626;
            border: 1px solid #fecaca;
        }

        .btn-reject:hover {
            background: #fef2f2;
            border-color: #f87171;
        }
    </style>

    <div class="invite-card">
        <span class="invite-badge">دعوت‌نامه همکاری</span>

        <h2 class="invite-title">
            دعوت به ورک‌اسپیس «{{ $invitation->workspace->name ?? 'ورک‌اسپیس' }}»
        </h2>

        <p class="invite-subtitle">
            شما برای پیوستن به این فضای کاری دعوت شده‌اید. می‌توانید دعوت را بپذیرید یا رد کنید.
        </p>

        @if (!empty($invitation->email))
            <div class="invite-email-box">
                ایمیل دعوت‌شده: <strong>{{ $invitation->email }}</strong>
            </div>
        @endif

        <div class="invite-actions">
            <form method="POST" action="{{ route('invitations.accept', $token) }}">
                @csrf
                <button type="submit" class="btn-accept">پذیرش دعوت</button>
            </form>

            <form method="POST" action="{{ route('invitations.reject', $token) }}">
                @csrf
                <button type="submit" class="btn-reject">رد دعوت</button>
            </form>
        </div>
    </div>
</div>