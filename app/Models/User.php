<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

// Add this:
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasRoles; // <-- add HasRoles here

    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'mobile',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'push_preferences' => 'array',
        ];
    }

    /** Phones / browsers this user turned mobile app notifications on for */
    public function pushSubscriptions()
    {
        return $this->hasMany(\App\Models\PushSubscription::class);
    }
	
    public function microsoftAccount()
    {
        return $this->hasOne(\App\Models\MicrosoftAccount::class);
    }

    public function ownedCalendarEvents()
    {
        return $this->hasMany(\App\Models\CalendarEvent::class, 'owner_user_id');
    }

    public function assignedCalendarEvents()
    {
        return $this->hasMany(\App\Models\CalendarEvent::class, 'assigned_to_user_id');
    }

    // 👉 ADD THIS RIGHT HERE
    public function calendarPreference()
    {
        return $this->hasOne(\App\Models\UserCalendarPreference::class);
    }

    public function messageThreads()
    {
        return $this->belongsToMany(MessageThread::class, 'message_thread_users')
            ->withPivot('last_read_at')
            ->orderByPivot('last_read_at', 'desc');
    }

    public function unreadMessageCount(): int
    {
        return $this->messageThreads()
            ->get()
            ->sum(fn ($thread) => $thread->unreadCountFor($this->id));
    }

    /** The employee record this login clocks in as (set in Admin → Time Tracking). */
    public function employee()
    {
        return $this->hasOne(Employee::class);
    }
}
