<?php

namespace App\Filament\Resources;

use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * An owner page over rows the club PC owns (bills, cash counts): the
 * website shows them and never changes them (local hub design, 8).
 */
abstract class ReadOnlyResource extends OwnerResource
{
    public const READ_ONLY = 'This belongs to the club’s counter, so it can only be changed there.';

    public static function getCreateAuthorizationResponse(): Response
    {
        return Response::deny(self::READ_ONLY);
    }

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return Response::deny(self::READ_ONLY);
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return Response::deny(self::READ_ONLY);
    }
}
