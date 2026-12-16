<?php

namespace App\Models;

use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['bill_id', 'method', 'amount_paise', 'user_id'])]
class Payment extends Model
{
    use HasUlids, RecordsSync;

    public const METHODS = ['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card'];

    protected function casts(): array
    {
        return ['amount_paise' => 'integer'];
    }
}
