<?php

namespace App\Console\Commands;

use App\Models\AgentChatFile;
use App\Services\Agent\Command\AgentChatFileService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes files sent on the Agent page once they're older than the keep period. Files
 * attached to a job are safe: attaching copies them into the job's folder, so only the
 * chat's own copy goes. The row stays, marked purged, so the chat still shows the name.
 * Also removes upload folders whose chat no longer exists.
 */
class PruneAgentChatFiles extends Command
{
    protected $signature = 'agent:prune-chat-files {--days=30 : Keep files this many days} {--dry-run : Only list what would be deleted}';

    protected $description = 'Delete Agent page chat uploads older than the keep period';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $dry = (bool) $this->option('dry-run');
        $cutoff = now()->subDays($days);
        $count = 0;
        $bytes = 0;

        AgentChatFile::whereNull('purged_at')
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->chunkById(200, function ($files) use ($dry, &$count, &$bytes) {
                foreach ($files as $file) {
                    $count++;
                    $bytes += (int) $file->size_bytes;
                    if ($dry) {
                        $this->line("Would delete file #{$file->id} {$file->original_name} ({$file->created_at->toDateString()})");

                        continue;
                    }
                    Storage::disk($file->disk)->delete($file->path);
                    $file->update(['purged_at' => now()]);
                }
            });

        // Folders left behind by chats that were deleted (e.g. with their user)
        $orphans = 0;
        $disk = Storage::disk(AgentChatFileService::DISK);
        $chatIds = collect($disk->directories('agent-uploads'))
            ->mapWithKeys(fn ($dir) => [basename($dir) => $dir])
            ->filter(fn ($dir, $id) => ctype_digit((string) $id));
        $existing = DB::table('agent_chats')->whereIn('id', $chatIds->keys())->pluck('id')->map(fn ($id) => (string) $id)->all();
        foreach ($chatIds->except($existing) as $dir) {
            $orphans++;
            $dry ? $this->line("Would delete folder {$dir} (its chat is gone)") : $disk->deleteDirectory($dir);
        }

        $size = $count ? ' (' . AgentChatFile::size($bytes) . ')' : '';
        $this->info(($dry ? 'Would delete' : 'Deleted') . " {$count} file(s){$size} older than {$days} days and {$orphans} orphaned folder(s).");

        return self::SUCCESS;
    }
}
