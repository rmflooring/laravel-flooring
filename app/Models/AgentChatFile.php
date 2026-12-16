<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file sent with a message on the Agent page, waiting to be attached to a job. */
class AgentChatFile extends Model
{
    public const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    protected $fillable = [
        'agent_chat_id', 'agent_chat_message_id', 'user_id', 'disk', 'path',
        'original_name', 'mime_type', 'extension', 'size_bytes', 'purged_at',
    ];

    protected $casts = ['purged_at' => 'datetime'];

    public function chat(): BelongsTo
    {
        return $this->belongsTo(AgentChat::class, 'agent_chat_id');
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(AgentChatMessage::class, 'agent_chat_message_id');
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/')
            || in_array(strtolower((string) $this->extension), ['heic', 'heif'], true);
    }

    public function isPdf(): bool
    {
        return $this->mime_type === 'application/pdf';
    }

    /** "photo.jpg (image, 2.1 MB)" */
    public function describe(): string
    {
        $kind = match (true) {
            $this->isImage() => 'image',
            $this->isPdf() => 'PDF',
            default => strtoupper((string) $this->extension) ?: 'file',
        };

        return "{$this->original_name} ({$kind}, " . self::size((int) $this->size_bytes) . ')';
    }

    public static function size(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
    }
}
