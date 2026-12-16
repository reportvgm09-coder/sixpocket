<?php

namespace App\Sync;

use Illuminate\Database\Eloquent\Model;

/**
 * Records every save and delete of a model whose table travels between the
 * club PC and the website. The entry is written inside the same transaction
 * as the change, so both commit or roll back together.
 */
trait RecordsSync
{
    public static function bootRecordsSync(): void
    {
        static::saved(fn (Model $model) => SyncRecorder::saved($model));
        static::deleted(fn (Model $model) => SyncRecorder::deleted($model));
    }
}
