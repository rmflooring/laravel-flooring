<?php

namespace App\Services\Agent\Command;

use App\Models\AgentAction;
use App\Models\AgentChat;
use App\Models\AgentChatFile;
use App\Models\Opportunity;
use App\Models\OpportunityDocument;
use App\Models\OpportunityDocumentLabel;
use App\Models\OpportunityNote;
use App\Models\User;
use App\Services\Agent\AgentToolValidationException;
use App\Services\DocumentStorageService;
use App\Services\MediaThumbnailService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Agent page tools that add to a job: attach the files sent in the chat, and add a note
 * (including a log of a call or email). Both happen straight away with Undo, like the
 * other write tools.
 */
class FileNoteTools
{
    private const MEDIA_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tiff', 'tif', 'heic', 'heif', 'avif', 'svg', 'mp4', 'mov', 'avi', 'mkv', 'webm', 'wmv', 'm4v', '3gp'];

    public function __construct(
        private LookupTools $lookups,
        private AgentActionService $actions,
        private AgentChatFileService $files,
    ) {}

    // ── attach_files ─────────────────────────────────────────────────────────

    /**
     * Copies files from the chat into the job's folder as ordinary documents, the same
     * way the Documents upload does: photos and videos go under Media (labelled Photos
     * unless told otherwise), everything else under Documents.
     */
    public function attachFiles(User $user, AgentChat $chat, array $in): array
    {
        if (! $this->allowed($user, 'create documents')) {
            return $this->denied('add documents to jobs');
        }

        $opp = Opportunity::with(['parentCustomer', 'jobSiteCustomer', 'projectManager'])->find((int) ($in['opportunity_id'] ?? 0));
        if (! $opp) {
            throw new AgentToolValidationException("There is no opportunity #{$in['opportunity_id']}.");
        }

        $ids = array_values(array_unique(array_map('intval', (array) ($in['file_ids'] ?? []))));
        if (! $ids) {
            throw new AgentToolValidationException('Say which files to attach (file_ids).');
        }

        $files = AgentChatFile::where('agent_chat_id', $chat->id)->whereIn('id', $ids)->orderBy('id')->get();
        $missing = array_diff($ids, $files->pluck('id')->all());
        if ($missing) {
            throw new AgentToolValidationException('There is no file #' . implode(', #', $missing) . ' in this chat.');
        }

        $purged = $files->whereNotNull('purged_at')->pluck('id');
        if ($purged->isNotEmpty()) {
            throw new AgentToolValidationException('File #' . $purged->implode(', #') . ' was deleted from the chat after '
                . AgentChatFileService::KEEP_DAYS . ' days. Ask the user to send it again.');
        }

        $already = collect($this->files->attachedTo($chat))
            ->filter(fn ($opps, $fileId) => in_array($fileId, $ids, true) && in_array($opp->id, $opps, true))
            ->keys();
        if ($already->isNotEmpty()) {
            throw new AgentToolValidationException('Already attached to this job: file #' . $already->implode(', #') . '.');
        }

        $labelId = null;
        if (! empty($in['label'])) {
            $labels = OpportunityDocumentLabel::where('is_active', true)->pluck('name', 'id');
            $labelId = $labels->search(fn ($name) => strcasecmp($name, trim($in['label'])) === 0) ?: null;
            if (! $labelId) {
                throw new AgentToolValidationException("There's no document label \"{$in['label']}\". Labels: " . $labels->implode(', ') . '.');
            }
        }
        $photosLabelId = OpportunityDocumentLabel::where('name', 'Photos')->where('is_active', true)->value('id');
        $description = trim((string) ($in['description'] ?? '')) ?: null;

        $disk = DocumentStorageService::disk();
        $folder = 'opportunities/' . $opp->storageFolderName();
        $documents = collect();

        foreach ($files as $file) {
            $ext = strtolower((string) $file->extension);
            $isMedia = str_starts_with((string) $file->mime_type, 'image/')
                || str_starts_with((string) $file->mime_type, 'video/')
                || in_array($ext, self::MEDIA_EXTENSIONS, true);

            $path = $folder . '/' . $this->freeName($disk, $folder, $file->original_name, $ext);
            Storage::disk($disk)->put($path, Storage::disk($file->disk)->get($file->path));
            DocumentStorageService::forceOpenPermissions($disk, $path);

            $doc = OpportunityDocument::create([
                'opportunity_id' => $opp->id,
                'disk' => $disk,
                'path' => $path,
                'original_name' => $file->original_name,
                'stored_name' => basename($path),
                'mime_type' => $file->mime_type,
                'extension' => $file->extension,
                'size_bytes' => $file->size_bytes,
                'category' => $isMedia ? 'media' : 'documents',
                'label_id' => $labelId ?? ($isMedia ? $photosLabelId : null),
                'description' => $description,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);

            app(MediaThumbnailService::class)->generate($doc, Storage::disk($file->disk)->path($file->path));
            $documents->push($doc);
        }

        $action = $this->actions->record($chat, $user, 'attach_files', 'opportunity', $opp->id, null, [
            'file_ids' => $files->pluck('id')->all(),
            'document_ids' => $documents->pluck('id')->all(),
            'names' => $files->pluck('original_name')->all(),
        ]);

        $media = $documents->where('category', 'media')->count();
        $docs = $documents->count() - $media;

        return [
            'result' => [
                'created' => true,
                'opportunity_id' => $opp->id,
                'attached' => $files->map(fn ($f) => $f->original_name)->all(),
                'filed_under' => array_filter([
                    $media ? "Media ({$media})" : null,
                    $docs ? "Documents ({$docs})" : null,
                ]),
                'action_id' => $action->id,
            ],
            'cards' => [$this->filesCard($opp, $files->pluck('original_name')->all(), $media && ! $docs, $action)],
            'summary' => "attach_files(#{$opp->id}): " . $files->pluck('original_name')->implode(', '),
        ];
    }

    // ── add_note ─────────────────────────────────────────────────────────────

    /** A note on the job's Notes tab, written as the user, the same as typing it there. */
    public function addNote(User $user, AgentChat $chat, array $in): array
    {
        if (! $this->allowed($user, 'view opportunities')) {
            return $this->denied('add notes to jobs');
        }

        $opp = Opportunity::with(['jobSiteCustomer', 'parentCustomer'])->find((int) ($in['opportunity_id'] ?? 0));
        if (! $opp) {
            throw new AgentToolValidationException("There is no opportunity #{$in['opportunity_id']}.");
        }

        $body = trim((string) ($in['body'] ?? ''));
        if ($body === '') {
            throw new AgentToolValidationException('The note is empty.');
        }
        if (mb_strlen($body) > 5000) {
            throw new AgentToolValidationException('Notes are limited to 5000 characters.');
        }

        $note = OpportunityNote::create([
            'opportunity_id' => $opp->id,
            'user_id' => $user->id,
            'body' => $body,
            'source' => 'agent',
        ]);

        $action = $this->actions->record($chat, $user, 'add_note', 'note', $note->id, null, ['body' => $body]);

        return [
            'result' => ['created' => true, 'opportunity_id' => $opp->id, 'note_id' => $note->id, 'action_id' => $action->id],
            'cards' => [$this->noteCard($opp, $note, $action)],
            'summary' => "add_note(#{$opp->id}): note #{$note->id}",
        ];
    }

    // ── Cards ────────────────────────────────────────────────────────────────

    public function filesCard(Opportunity $opp, array $names, bool $allMedia, AgentAction $action): array
    {
        $shown = array_slice($names, 0, 4);
        $more = count($names) - count($shown);

        return [
            'type' => 'files',
            'id' => $action->id,
            'opportunity_id' => $opp->id,
            'title' => $this->jobTitle($opp),
            'badge' => count($names) === 1 ? '1 file' : count($names) . ' files',
            'lines' => [implode(', ', $shown) . ($more ? " and {$more} more" : '')],
            'url' => route($allMedia ? 'pages.opportunities.media.index' : 'pages.opportunities.documents.index', $opp),
            'action' => ['id' => $action->id, 'label' => $action->label(), 'undone' => false],
        ];
    }

    public function noteCard(Opportunity $opp, OpportunityNote $note, AgentAction $action): array
    {
        return [
            'type' => 'note',
            'id' => $note->id,
            'opportunity_id' => $opp->id,
            'title' => $this->jobTitle($opp),
            'badge' => 'Note',
            'lines' => [Str::limit($note->body, 160)],
            'url' => route('pages.opportunities.show', $opp),
            'action' => ['id' => $action->id, 'label' => $action->label(), 'undone' => false],
        ];
    }

    private function jobTitle(Opportunity $opp): string
    {
        return ($opp->jobSiteOrParentName() ?: "Opportunity #{$opp->id}") . ($opp->job_no ? " · Job {$opp->job_no}" : '');
    }

    /** The original name, made safe, with _1, _2... if the job folder already has it. */
    private function freeName(string $disk, string $folder, string $original, string $ext): string
    {
        $stem = trim(preg_replace('/[^\w\-.]/', '_', pathinfo($original, PATHINFO_FILENAME)), '_') ?: 'file';
        $suffix = $ext ? ".{$ext}" : '';
        $name = $stem . $suffix;
        for ($i = 1; Storage::disk($disk)->exists("{$folder}/{$name}"); $i++) {
            $name = "{$stem}_{$i}{$suffix}";
        }

        return $name;
    }

    private function allowed(User $user, string $permission): bool
    {
        return $user->hasRole('admin') || $user->can($permission);
    }

    private function denied(string $what): array
    {
        return [
            'result' => ['authorized' => false, 'message' => "This user doesn't have permission to {$what}."],
            'cards' => [],
            'summary' => "denied: {$what}",
        ];
    }
}
