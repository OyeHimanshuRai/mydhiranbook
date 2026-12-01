<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A signed-in phone. Not tenant-scoped on purpose: it is read before any shop context exists (at sign-in) and always by token or by
 * user, never listed across shops. shop_id is set explicitly from the user.
 */
class MobileDeviceSession extends Model
{
    protected $guarded = [];
    protected $casts = ['last_seen_at' => 'datetime', 'ended_at' => 'datetime'];
    protected $hidden = ['push_token'];

    public function user() { return $this->belongsTo(User::class); }
    public function isLive(): bool { return $this->ended_at === null; }
}
