<?php

namespace App\Http\Controllers;

use App\Models\ChatAttachment;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\ChatParticipant;
use App\Models\User;
use App\Services\AuditService;
use App\Support\SecurityInputSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChatController extends Controller
{
    public const MAX_FILE_SIZE_KB = 15360; // 15 MB
    public const MAX_FILES_PER_MESSAGE = 5;

    /** @var array<int, string> */
    private const ALLOWED_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'webp', 'gif',
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'zip',
    ];

    /** @var array<int, string> */
    private const BLOCKED_EXTENSIONS = [
        'php', 'phtml', 'phar', 'js', 'mjs', 'cjs', 'html', 'htm', 'svg',
        'exe', 'dll', 'bat', 'cmd', 'sh', 'bash', 'ps1', 'vbs', 'jar',
    ];

    /** @var array<int, string> */
    private const BLOCKED_MIME_KEYWORDS = [
        'php', 'html', 'xhtml', 'svg', 'javascript', 'ecmascript',
        'x-msdownload', 'x-dosexec', 'x-sh', 'shellscript', 'x-bat', 'powershell',
    ];

    /** @var array<int, string> */
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    /** @var array<int, string> */
    private const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public static function unreadCountCacheKey(int $userId): string
    {
        return "guru:user_{$userId}_unread_chat_count";
    }

    /**
     * @param  iterable<int|string>  $userIds
     */
    public static function forgetUnreadCacheForUsers(iterable $userIds): void
    {
        foreach ($userIds as $id) {
            $uid = (int) $id;
            if ($uid > 0) {
                Cache::forget(self::unreadCountCacheKey($uid));
            }
        }
    }

    public static function totalUnreadCountForUser(int $userId): int
    {
        return (int) Cache::remember(
            self::unreadCountCacheKey($userId),
            now()->addMinutes(5),
            fn () => (int) DB::table('chat_messages')
                ->join('chat_participants', 'chat_participants.conversation_id', '=', 'chat_messages.conversation_id')
                ->where('chat_participants.user_id', $userId)
                ->where('chat_messages.sender_id', '!=', $userId)
                ->where(function ($q) {
                    $q->whereNull('chat_participants.last_read_at')
                        ->orWhereColumn('chat_messages.created_at', '>', 'chat_participants.last_read_at');
                })
                ->count()
        );
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $requestedConversationId = (int) $request->query('conversation', 0);

        $conversations = ChatConversation::query()
            ->whereHas('participants', fn ($q) => $q->where('user_id', $user->id))
            ->with([
                'participants.user:id,name,email,role,department,is_active',
                'latestMessage.sender:id,name',
                'latestMessage.attachments:id,message_id,original_name,is_image',
            ])
            ->orderByRaw('COALESCE(last_message_at, created_at) DESC')
            ->orderByDesc('id')
            ->get();

        $activeConversation = null;
        if ($requestedConversationId > 0) {
            $activeConversation = $conversations->firstWhere('id', $requestedConversationId);
        }
        if ($activeConversation === null) {
            $activeConversation = $conversations->first();
        }

        if ($activeConversation !== null) {
            $myParticipant = $activeConversation->participants->firstWhere('user_id', $user->id);
            if ($myParticipant) {
                $myParticipant->forceFill(['last_read_at' => now()])->save();
            }
        }

        $unreadByConversation = $this->unreadCountsByConversation((int) $user->id);

        $formattedConversations = $conversations->map(function (ChatConversation $conv) use ($user, $unreadByConversation) {
            $others = $conv->participants
                ->filter(fn (ChatParticipant $p) => (int) $p->user_id !== (int) $user->id)
                ->map(fn (ChatParticipant $p) => $p->user)
                ->filter()
                ->values();

            $firstOther = $others->first();
            $displayTitle = $conv->type === ChatConversation::TYPE_DIRECT
                ? ($firstOther?->name ?? 'Direct Chat')
                : ($conv->title ?: 'Staff Group');

            $subtitle = $conv->type === ChatConversation::TYPE_DIRECT
                ? ($firstOther ? ucwords(str_replace('_', ' ', (string) $firstOther->role)) : 'Staff Member')
                : ($conv->participants->count() . ' members');

            $latest = $conv->latestMessage;
            $previewText = 'No messages yet';
            if ($latest) {
                $bodyPreview = trim((string) ($latest->body ?? ''));
                if ($bodyPreview !== '') {
                    $previewText = Str::limit($bodyPreview, 72);
                } elseif ($latest->attachments->isNotEmpty()) {
                    $count = $latest->attachments->count();
                    $previewText = $count === 1
                        ? 'Attachment: ' . $latest->attachments->first()->original_name
                        : "{$count} attachments shared";
                }
            }

            return [
                'id' => $conv->id,
                'type' => $conv->type,
                'title' => $displayTitle,
                'subtitle' => $subtitle,
                'participant_count' => $conv->participants->count(),
                'participants' => $conv->participants->map(fn (ChatParticipant $p) => [
                    'id' => $p->user?->id,
                    'name' => $p->user?->name ?? 'Unknown User',
                    'role' => $p->user?->role ?? 'staff',
                    'department' => $p->user?->department,
                ])->values()->all(),
                'unread_count' => (int) ($unreadByConversation[$conv->id] ?? 0),
                'last_message_preview' => $previewText,
                'last_message_sender' => $latest?->sender?->name,
                'last_message_at' => ($conv->last_message_at ?? $conv->created_at)?->toIso8601String(),
            ];
        })->values();

        $activeMessages = [];
        if ($activeConversation !== null) {
            $activeMessages = $this->loadConversationMessages($activeConversation, 0);
        }

        $directoryUsers = User::query()
            ->where('is_active', true)
            ->where('id', '!=', $user->id)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'department'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => ucwords(str_replace('_', ' ', (string) $u->role)),
                'department' => $u->department ?: 'Hospital Staff',
            ])
            ->values();

        return Inertia::render('Chat/Index', [
            'conversations' => $formattedConversations,
            'activeConversationId' => $activeConversation?->id,
            'initialHasExplicitSelection' => $requestedConversationId > 0 && $activeConversation !== null,
            'messages' => $activeMessages,
            'directoryUsers' => $directoryUsers,
            'limits' => [
                'maxFileMb' => (int) (self::MAX_FILE_SIZE_KB / 1024),
                'maxFilesPerMessage' => self::MAX_FILES_PER_MESSAGE,
                'allowedExtensions' => self::ALLOWED_EXTENSIONS,
            ],
        ]);
    }

    public function startDirect(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'recipient_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $recipientId = (int) $validated['recipient_id'];
        if ($recipientId === (int) $user->id) {
            throw ValidationException::withMessages([
                'recipient_id' => 'Please choose another staff user to start a direct chat.',
            ]);
        }

        $recipient = User::query()
            ->where('id', $recipientId)
            ->where('is_active', true)
            ->first();

        if (!$recipient) {
            throw ValidationException::withMessages([
                'recipient_id' => 'Selected staff user is not active.',
            ]);
        }

        $directKey = ChatConversation::directKeyFor((int) $user->id, $recipientId);

        $conversation = DB::transaction(function () use ($directKey, $user, $recipientId) {
            $existing = ChatConversation::query()
                ->where('direct_key', $directKey)
                ->first();

            if ($existing) {
                ChatParticipant::firstOrCreate(
                    ['conversation_id' => $existing->id, 'user_id' => $user->id],
                    ['joined_at' => now()]
                );
                ChatParticipant::firstOrCreate(
                    ['conversation_id' => $existing->id, 'user_id' => $recipientId],
                    ['joined_at' => now()]
                );

                return $existing;
            }

            $created = ChatConversation::create([
                'type' => ChatConversation::TYPE_DIRECT,
                'direct_key' => $directKey,
                'created_by' => $user->id,
                'last_message_at' => now(),
            ]);

            ChatParticipant::create([
                'conversation_id' => $created->id,
                'user_id' => $user->id,
                'last_read_at' => now(),
                'joined_at' => now(),
            ]);

            ChatParticipant::create([
                'conversation_id' => $created->id,
                'user_id' => $recipientId,
                'last_read_at' => null,
                'joined_at' => now(),
            ]);

            return $created;
        });

        return redirect()->route('chat.index', ['conversation' => $conversation->id]);
    }

    public function createGroup(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'participant_ids' => ['required', 'array', 'min:1'],
            'participant_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $title = SecurityInputSanitizer::cleanText($validated['title'], 150);
        if ($title === '') {
            throw ValidationException::withMessages([
                'title' => 'Group name is required.',
            ]);
        }

        $participantIds = User::query()
            ->where('is_active', true)
            ->whereIn('id', $validated['participant_ids'])
            ->where('id', '!=', $user->id)
            ->pluck('id')
            ->all();

        if (empty($participantIds)) {
            throw ValidationException::withMessages([
                'participant_ids' => 'Select at least one active staff user for the group.',
            ]);
        }

        $conversation = DB::transaction(function () use ($user, $title, $participantIds) {
            $group = ChatConversation::create([
                'type' => ChatConversation::TYPE_GROUP,
                'title' => $title,
                'created_by' => $user->id,
                'last_message_at' => now(),
            ]);

            ChatParticipant::create([
                'conversation_id' => $group->id,
                'user_id' => $user->id,
                'last_read_at' => now(),
                'joined_at' => now(),
            ]);

            foreach ($participantIds as $memberId) {
                ChatParticipant::create([
                    'conversation_id' => $group->id,
                    'user_id' => $memberId,
                    'last_read_at' => null,
                    'joined_at' => now(),
                ]);
            }

            return $group;
        });

        return redirect()->route('chat.index', ['conversation' => $conversation->id])
            ->with('status', "Group chat \"{$title}\" created.");
    }

    public function messages(Request $request, ChatConversation $conversation): JsonResponse
    {
        $user = $request->user();
        $participant = $this->assertParticipant($conversation, (int) $user->id);

        $afterId = max(0, (int) $request->query('after_id', 0));
        $messages = $this->loadConversationMessages($conversation, $afterId);

        $participant->forceFill(['last_read_at' => now()])->save();

        return response()->json([
            'conversation_id' => $conversation->id,
            'messages' => $messages,
            'unread_total' => self::totalUnreadCountForUser((int) $user->id),
        ]);
    }

    public function sendMessage(Request $request, ChatConversation $conversation): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $participant = $this->assertParticipant($conversation, (int) $user->id);

        $validated = $request->validate([
            'body' => ['nullable', 'string', 'max:4000'],
            'attachments' => ['nullable', 'array', 'max:' . self::MAX_FILES_PER_MESSAGE],
            'attachments.*' => ['file', 'max:' . self::MAX_FILE_SIZE_KB],
        ]);

        $cleanBody = SecurityInputSanitizer::cleanNullableMultilineText($validated['body'] ?? null, 4000);
        /** @var array<int, UploadedFile> $files */
        $files = $request->file('attachments', []) ?: [];

        if (($cleanBody === null || $cleanBody === '') && empty($files)) {
            throw ValidationException::withMessages([
                'body' => 'Enter a message or attach at least one file.',
            ]);
        }

        $validatedFiles = [];
        foreach ($files as $idx => $file) {
            $ext = strtolower((string) $file->getClientOriginalExtension());
            $mime = strtolower((string) ($file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream'));

            if (in_array($ext, self::BLOCKED_EXTENSIONS, true) || !in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                throw ValidationException::withMessages([
                    "attachments.{$idx}" => "File type .{$ext} is not permitted for chat sharing.",
                ]);
            }

            foreach (self::BLOCKED_MIME_KEYWORDS as $badKeyword) {
                if (str_contains($mime, $badKeyword)) {
                    throw ValidationException::withMessages([
                        "attachments.{$idx}" => "File content ({$mime}) is blocked for security.",
                    ]);
                }
            }

            $isImage = in_array($ext, self::IMAGE_EXTENSIONS, true) && in_array($mime, self::IMAGE_MIMES, true);

            $validatedFiles[] = [
                'file' => $file,
                'ext' => $ext,
                'mime' => $mime,
                'is_image' => $isImage,
                'original_name' => SecurityInputSanitizer::cleanText(basename((string) $file->getClientOriginalName()), 255) ?: ('file.' . $ext),
                'size_bytes' => (int) ($file->getSize() ?? 0),
            ];
        }

        $message = DB::transaction(function () use ($conversation, $user, $participant, $cleanBody, $validatedFiles) {
            $msg = ChatMessage::create([
                'conversation_id' => $conversation->id,
                'sender_id' => $user->id,
                'body' => $cleanBody,
            ]);

            $dir = 'chat_attachments/' . $conversation->id . '/' . now()->format('Y/m');
            foreach ($validatedFiles as $item) {
                /** @var UploadedFile $file */
                $file = $item['file'];
                $storedName = Str::uuid()->toString() . '.' . $item['ext'];
                $storedPath = Storage::disk('local')->putFileAs($dir, $file, $storedName);

                ChatAttachment::create([
                    'message_id' => $msg->id,
                    'disk' => 'local',
                    'path' => $storedPath,
                    'original_name' => $item['original_name'],
                    'mime_type' => $item['mime'],
                    'size_bytes' => $item['size_bytes'],
                    'is_image' => $item['is_image'],
                ]);
            }

            $conversation->forceFill(['last_message_at' => now()])->save();
            $participant->forceFill(['last_read_at' => now()])->save();

            return $msg->load(['sender:id,name,role', 'attachments']);
        });

        if (!empty($validatedFiles)) {
            AuditService::log(
                'chat.file_shared',
                ChatMessage::class,
                $message->id,
                sprintf('Shared %d file(s) in chat conversation #%d', count($validatedFiles), $conversation->id),
                null,
                ['files' => collect($validatedFiles)->pluck('original_name')->all()]
            );
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $this->formatMessage($message),
                'unread_total' => self::totalUnreadCountForUser((int) $user->id),
            ], 201);
        }

        return redirect()->route('chat.index', ['conversation' => $conversation->id]);
    }

    public function downloadAttachment(Request $request, ChatAttachment $attachment): StreamedResponse
    {
        $attachment->loadMissing('message.conversation');
        $conversation = $attachment->message?->conversation;
        abort_if($conversation === null, 404);

        $this->assertParticipant($conversation, (int) $request->user()->id);

        $disk = $attachment->disk ?: 'local';
        abort_unless(Storage::disk($disk)->exists($attachment->path), 404, 'Attachment file missing.');

        $safeName = str_replace(['"', "\r", "\n", '\\', '/'], '_', basename((string) $attachment->original_name));
        if ($safeName === '') {
            $safeName = 'attachment';
        }

        $mime = strtolower((string) ($attachment->mime_type ?: 'application/octet-stream'));
        $allowInline = $request->boolean('inline')
            && ($attachment->is_image && in_array($mime, self::IMAGE_MIMES, true) || $mime === 'application/pdf');

        if ($allowInline) {
            return Storage::disk($disk)->response($attachment->path, $safeName, [
                'Content-Type' => $mime,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, max-age=3600',
            ]);
        }

        return Storage::disk($disk)->download($attachment->path, $safeName, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json([
            'unread_count' => self::totalUnreadCountForUser((int) $request->user()->id),
        ]);
    }

    private function assertParticipant(ChatConversation $conversation, int $userId): ChatParticipant
    {
        $participant = $conversation->participants()
            ->where('user_id', $userId)
            ->first();

        abort_unless($participant !== null, 403, 'You are not a participant in this conversation.');

        return $participant;
    }

    /**
     * @return array<int, int>
     */
    private function unreadCountsByConversation(int $userId): array
    {
        return DB::table('chat_messages')
            ->join('chat_participants', 'chat_participants.conversation_id', '=', 'chat_messages.conversation_id')
            ->where('chat_participants.user_id', $userId)
            ->where('chat_messages.sender_id', '!=', $userId)
            ->where(function ($q) {
                $q->whereNull('chat_participants.last_read_at')
                    ->orWhereColumn('chat_messages.created_at', '>', 'chat_participants.last_read_at');
            })
            ->groupBy('chat_messages.conversation_id')
            ->selectRaw('chat_messages.conversation_id, COUNT(*) as cnt')
            ->pluck('cnt', 'conversation_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loadConversationMessages(ChatConversation $conversation, int $afterId = 0): array
    {
        $query = ChatMessage::query()
            ->where('conversation_id', $conversation->id)
            ->with(['sender:id,name,role', 'attachments']);

        if ($afterId > 0) {
            return $query
                ->where('id', '>', $afterId)
                ->orderBy('id')
                ->limit(150)
                ->get()
                ->map(fn (ChatMessage $m) => $this->formatMessage($m))
                ->values()
                ->all();
        }

        return $query
            ->orderByDesc('id')
            ->limit(120)
            ->get()
            ->reverse()
            ->values()
            ->map(fn (ChatMessage $m) => $this->formatMessage($m))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatMessage(ChatMessage $message): array
    {
        return [
            'id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'sender_id' => $message->sender_id,
            'sender_name' => $message->sender?->name ?? 'Staff User',
            'sender_role' => $message->sender ? ucwords(str_replace('_', ' ', (string) $message->sender->role)) : '',
            'body' => $message->body,
            'created_at' => $message->created_at?->toIso8601String(),
            'attachments' => $message->attachments->map(function (ChatAttachment $att) {
                return [
                    'id' => $att->id,
                    'original_name' => $att->original_name,
                    'mime_type' => $att->mime_type,
                    'size_bytes' => $att->size_bytes,
                    'size_formatted' => $this->formatBytes((int) $att->size_bytes),
                    'is_image' => (bool) $att->is_image,
                    'is_pdf' => strtolower((string) $att->mime_type) === 'application/pdf',
                    'download_url' => route('chat.attachments.download', ['attachment' => $att->id]),
                    'inline_url' => route('chat.attachments.download', ['attachment' => $att->id, 'inline' => 1]),
                ];
            })->values()->all(),
        ];
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1) . ' KB';
        }

        return number_format($bytes / 1048576, 1) . ' MB';
    }
}
