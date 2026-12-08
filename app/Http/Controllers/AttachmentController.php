<?php

namespace App\Http\Controllers;

use App\Http\Requests\AttachmentRequest;
use App\Http\Resources\Attachment\AttachmentIndexResource;
use App\Http\Resources\Attachment\AttachmentStoreResource;
use App\Models\Attachment;
use App\Models\project;
use App\Models\task;
use App\Models\workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AttachmentController extends Controller
{
    //     public function __construct()
    // {
    //     $this->authorizeResource(Attachment::class);
    // }
    /**
     * Display a listing of the resource.
     */
    public function index(Workspace $workspace, Project $project, Task $task)
    {
        $this->authorize('view', $task);

        return response()->json([
            'status' => 'success',
           'data'   => AttachmentIndexResource::collection($task->attachments),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(AttachmentRequest $request, Workspace $workspace, Project $project, Task $task)
    {
        $this->authorize('create', [Attachment::class, $task]);

       $validated= $request->validated();

        $file = $validated['file'];
        $path = $file->store('attachments','local');

        try {
            $attachment = DB::transaction(function () use ($request, $task, $file, $path) {
                return $task->attachments()->create([
                    'user_id' => Auth::id(),
                    'original_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'file_size' => $file->getSize(),
                    'file_type' => $file->getClientMimeType(),
                ]);
                
            });

            return response()->json([
                'status' => 'success',
                'message' => 'فایل با موفقیت اضافه شد',
                'data'    => new AttachmentStoreResource($attachment),
            ]);
        } catch (\Throwable $e) {
            if ($path && Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
            }

            throw $e;
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Workspace $workspace, Project $project, Task $task, Attachment $attachment)
    {
        $this->authorize('delete', $attachment);

        $filePath = $attachment->file_path;

        DB::transaction(function () use ($attachment, $filePath) {
            $attachment->delete();

            // معنیش اینه این کار را همین الان انجام نده؛ نگهش دار تا مطمئن شویم تغییرات دیتابیس کاملاً تأیید و ثبت نهایی
            // یا همون کامیت شدن بعد اجرا کن
            // جاهایی که بدردمیخوره: برای کارهایی که بیرون از دیتابیسه و اگه زودتر از قطعی شدن دیتابیس انجام بشه باعث ناهماهنگی میشن
            // مثل ارسال ایمیل یا نوتیف به صف یا پاک کردن یه فایل از دیسک بعد از حذف رکوردش تو دیتابیس یا صدا زدن یه ایونت بیرونی
            DB::afterCommit(function () use ($filePath) {
                if ($filePath && Storage::disk('local')->exists($filePath)) {
                    Storage::disk('local')->delete($filePath);
                }
            });
        });

        return response()->json([
            'status' => 'success',
            'message' => 'فایل با موفقیت حذف شد',
        ]);
    }

    //.env نوشتن لوکال هم اینجا هم تو متد دلیت برای اینه که اگهروزی 
    // تغییر کرد دیگه عکسا قاطی پاتی ذخیره نشن همه رو همینذخیره بشه
    // اول گزاشتم رو پرایوت ولی تو فایل کانفیگ فایل سیستم پرایوت رو فراخونی نمیکرد و ارور میگرفت دیگه گزاشتم لوکال
    public function download(Workspace $workspace, Project $project, Task $task, Attachment $attachment)
    {
        $this->authorize('download', $attachment);

        if (!Storage::disk('local')->exists($attachment->file_path)) {
            return response()->json([
                'status' => 'error',
                'message' => 'فایل یافت نشد.',
            ],404);
        }

        return Storage::disk('local')->download($attachment->file_path, $attachment->original_name);
    }
}
