<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\OwnerOnly;
use App\Http\Middleware\AuthenticateOwner;
use App\Models\Club;
use Filament\Resources\Resource;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * An owner page listing the club's own rows. Every action checks the login,
 * so a Livewire request made straight to a page is refused like the page.
 */
abstract class OwnerResource extends Resource
{
    use OwnerOnly {
        canAccess as private ownerCanAccess;
    }

    public static function getAuthorizationResponse(string|\UnitEnum $action, ?Model $record = null): Response
    {
        return self::ownerCanAccess() ? parent::getAuthorizationResponse($action, $record) : Response::deny(AuthenticateOwner::REFUSED);
    }

    public static function canAccess(array $parameters = []): bool
    {
        return self::ownerCanAccess() && parent::canAccess();
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        return $query->where($query->getModel()->qualifyColumn('club_id'), Club::current()->id);
    }

    /**
     * Rows anything points at can't be deleted (admin design, 11).
     */
    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        if (method_exists($record, 'inUse') && $record->inUse()) {
            return Response::deny('This is in use, so it can only be switched off or hidden.');
        }

        return parent::getDeleteAuthorizationResponse($record);
    }
}
