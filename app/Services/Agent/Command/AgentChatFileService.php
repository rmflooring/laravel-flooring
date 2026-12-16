<?php

namespace App\Services\Agent\Command;

use App\Models\AgentAction;
use App\Models\AgentChat;
use App\Models\AgentChatFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

/**
 * Files sent with a message on the Agent page: storing them until they're attached to a
 * job, and showing them to Claude.
 *
 * Claude sees the files of the message being answered (photos scaled down, PDFs as
 * documents) so it can tell what they are and read them. Earlier files are only listed
 * by name in the system prompt, so a long chat doesn't resend them every turn.
 */
class AgentChatFileService
{
    public const DISK = 'local';

    public const MAX_FILES = 10;

    public const MAX_KB = 25600; // 25 MB per file

    /** agent:prune-chat-files deletes the chat's copy after this long (scheduled daily). */
    public const KEEP_DAYS = 30;

    /** What Claude is shown per message; anything over is listed by name only. */
    public const MAX_IMAGES_SHOWN = 6;

    public const MAX_PDFS_SHOWN = 2;

    public const MAX_PDF_BYTES = 10 * 1024 * 1024;

    private const IMAGE_EDGE = 1568; // longest side; larger only costs tokens

    /**
     * @param  UploadedFile[]  $uploads
     * @return Collection<int, AgentChatFile>
     */
    public function store(AgentChat $chat, User $user, array $uploads): Collection
    {
        return collect($uploads)->map(function (UploadedFile $file) use ($chat, $user) {
            $ext = strtolower($file->getClientOriginalExtension());
            $path = $file->storeAs("agent-uploads/{$chat->id}", Str::uuid() . ($ext ? ".{$ext}" : ''), self::DISK);

            return AgentChatFile::create([
                'agent_chat_id' => $chat->id,
                'user_id' => $user->id,
                'disk' => self::DISK,
                'path' => $path,
                'original_name' => Str::limit($file->getClientOriginalName(), 240, ''),
                'mime_type' => $file->getMimeType(),
                'extension' => $ext ?: null,
                'size_bytes' => $file->getSize(),
            ]);
        });
    }

    /**
     * The user turn sent to Claude for a message with files: the text, a list of the
     * files with their ids, then the photos and PDFs themselves.
     *
     * @param  Collection<int, AgentChatFile>  $files
     */
    public function userContent(string $text, Collection $files): array
    {
        $blocks = [];
        $images = 0;
        $pdfs = 0;
        $notShown = [];

        foreach ($files as $file) {
            $block = null;
            if (in_array($file->mime_type, AgentChatFile::IMAGE_TYPES, true) && $images < self::MAX_IMAGES_SHOWN) {
                $block = $this->imageBlock($file);
                $images += $block ? 1 : 0;
            } elseif ($file->isPdf() && $pdfs < self::MAX_PDFS_SHOWN && $file->size_bytes <= self::MAX_PDF_BYTES) {
                $block = $this->pdfBlock($file);
                $pdfs += $block ? 1 : 0;
            }

            if ($block) {
                $blocks[] = ['type' => 'text', 'text' => "File #{$file->id}: {$file->original_name}"];
                $blocks[] = $block;
            } else {
                $notShown[] = $file;
            }
        }

        $list = $files->map(fn (AgentChatFile $f) => "- file #{$f->id}: " . $f->describe())->implode("\n");
        $note = "[The user attached these files to this message:\n{$list}";
        if ($notShown) {
            $note .= "\nYou can't see the contents of: " . collect($notShown)->pluck('original_name')->implode(', ')
                . '. Go by the file name and what the user says.';
        }
        $note .= ']';

        return [['type' => 'text', 'text' => trim($text) . "\n\n" . $note], ...$blocks];
    }

    /** Every file in the chat with its id and where it went, for the system prompt. */
    public function chatFilesSummary(AgentChat $chat): string
    {
        $files = AgentChatFile::where('agent_chat_id', $chat->id)->orderBy('id')->get();
        if ($files->isEmpty()) {
            return 'None.';
        }

        $attachedTo = $this->attachedTo($chat);

        return $files->map(function (AgentChatFile $f) use ($attachedTo) {
            $where = isset($attachedTo[$f->id])
                ? 'attached to opportunity #' . implode(', #', $attachedTo[$f->id])
                : 'not attached to a job yet';
            if ($f->purged_at) {
                $where .= '; deleted from the chat after ' . self::KEEP_DAYS . ' days, so it can\'t be attached any more (ask them to send it again)';
            }

            return "- file #{$f->id}: " . $f->describe() . " — {$where}";
        })->implode("\n");
    }

    /** file id => opportunity ids it is attached to (undone attachments don't count). */
    public function attachedTo(AgentChat $chat): array
    {
        $map = [];
        AgentAction::where('agent_chat_id', $chat->id)
            ->where('action', 'attach_files')
            ->whereNull('undone_at')
            ->get()
            ->each(function (AgentAction $a) use (&$map) {
                foreach ($a->after['file_ids'] ?? [] as $fileId) {
                    $map[$fileId][] = $a->subject_id;
                }
            });

        return $map;
    }

    private function imageBlock(AgentChatFile $file): ?array
    {
        $bytes = Storage::disk($file->disk)->get($file->path);

        return $bytes ? $this->imageBlockFromBytes($bytes, "chat file #{$file->id}") : null;
    }

    private function pdfBlock(AgentChatFile $file): ?array
    {
        $bytes = Storage::disk($file->disk)->get($file->path);

        return $bytes ? $this->pdfBlockFromBytes($bytes) : null;
    }

    /** An image scaled to what Claude can use, as an image block (also used by the email agent). */
    public function imageBlockFromBytes(string $bytes, string $what = 'image'): ?array
    {
        try {
            $image = (new ImageManager(new Driver()))->decodeBinary($bytes);
            $image->scaleDown(self::IMAGE_EDGE, self::IMAGE_EDGE);
            $jpeg = (string) $image->encodeUsingMediaType('image/jpeg', quality: 82);
        } catch (\Throwable $e) {
            Log::warning('[Agent] could not read an image', ['what' => $what, 'message' => $e->getMessage()]);

            return null;
        }

        return ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => 'image/jpeg', 'data' => base64_encode($jpeg)]];
    }

    /** A PDF as a document block, or null if it's too big for Claude (also used by the email agent). */
    public function pdfBlockFromBytes(string $bytes): ?array
    {
        if (strlen($bytes) > self::MAX_PDF_BYTES) {
            return null;
        }
        // The API refuses PDFs over 100 pages, which would fail the whole message. A rough
        // count is enough: compressed page trees count as 0 and go through.
        if (! $bytes || preg_match_all('#/Type\s*/Page[^s]#', $bytes) > 100) {
            return null;
        }

        return ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode($bytes)]];
    }
}
