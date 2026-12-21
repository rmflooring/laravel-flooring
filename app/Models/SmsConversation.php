<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SmsConversation extends Model
{
    protected $fillable = [
        'phone',
        'channel',
        'customer_id',
        'opportunity_id',
        'installer_id',
        'project_manager_id',
        'last_message_at',
        'unread_count',
        'status',
    ];

    protected $casts = [
        'last_message_at' => 'datetime',
        'unread_count'    => 'integer',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function installer(): BelongsTo
    {
        return $this->belongsTo(Installer::class);
    }

    public function projectManager(): BelongsTo
    {
        return $this->belongsTo(ProjectManager::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SmsMessage::class, 'conversation_id')->orderBy('created_at');
    }

    public function latestMessage(): HasMany
    {
        return $this->hasMany(SmsMessage::class, 'conversation_id')->latest()->limit(1);
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->where('unread_count', '>', 0);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function scopeArchived(Builder $query): Builder
    {
        return $query->where('status', 'archived');
    }

    public function isArchived(): bool
    {
        return $this->status === 'archived';
    }

    public function displayName(): string
    {
        return $this->customer?->name
            ?? ($this->installer ? ($this->installer->company_name ?: $this->installer->contact_name) : null)
            ?? $this->projectManager?->name
            ?? $this->phone;
    }

    /** Who the number belongs to: Installer, PM, or null for a customer or unknown number. */
    public function contactLabel(): ?string
    {
        return match (true) {
            $this->installer_id !== null => 'Installer',
            $this->project_manager_id !== null => 'PM',
            default => null,
        };
    }

    public function isUnknown(): bool
    {
        return $this->customer_id === null && $this->installer_id === null && $this->project_manager_id === null;
    }
}
