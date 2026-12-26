<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Someone asked for a sign-in code. A row is made for a stranger's number
 * too, without a code, so that the site answers both alike.
 */
#[Fillable(['phone', 'code_hash', 'sent_at'])]
class LoginCode extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['sent_at' => 'immutable_datetime', 'used_at' => 'immutable_datetime'];
    }

    /** Keyed, because a million plain hashes are quickly tried. */
    public function hashOf(string $code): string
    {
        return hash_hmac('sha256', $this->id.'|'.$code, (string) config('app.key'));
    }
}
