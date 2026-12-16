<?php

namespace App\Http\Controllers\Hub;

use App\Http\Controllers\Controller;
use App\Hub\HubRefused;
use App\Hub\HubState;
use App\Hub\HubUnreachable;
use App\Hub\PairWithWebsite;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * First run on the club PC: type the website address and the owner's code.
 */
class SetupController extends Controller
{
    public function create(): View|RedirectResponse
    {
        $state = HubState::load();
        if ($state->isPaired() && ! $state->replaced) {
            return redirect('/login');
        }

        return view('hub.setup', ['website' => $state->website ?? config('sixpocket.hub.website')]);
    }

    public function store(Request $request, PairWithWebsite $pair): RedirectResponse
    {
        try {
            $this->pair($request, $pair);
        } catch (ValidationException $e) {
            // Always back to this screen: there is no other page to return to.
            return redirect('/setup')->withErrors($e->errors())->withInput($request->only('website', 'code'));
        }

        return redirect('/login');
    }

    private function pair(Request $request, PairWithWebsite $pair): void
    {
        $data = $request->validate([
            'website' => ['required', 'url:https,http', 'max:200', function (string $attribute, mixed $value, Closure $fail) {
                // the pairing code, the PC's token and staff logins travel on this link:
                // plain http only for a website on this machine, when testing
                $local = in_array(parse_url((string) $value, PHP_URL_HOST), ['127.0.0.1', 'localhost', '[::1]'], true);
                if (parse_url((string) $value, PHP_URL_SCHEME) !== 'https' && ! $local) {
                    $fail('Enter the website address, starting with https://');
                }
            }],
            'code' => ['required', 'string', 'max:20'],
        ], [
            'website.required' => 'Enter the website address.',
            'website.url' => 'Enter the website address, starting with https://',
            'code.required' => 'Enter the pairing code from the owner.',
        ]);

        try {
            $pair->handle($data['website'], $data['code'], gethostname() ?: 'Club PC');
        } catch (HubRefused $e) {
            throw ValidationException::withMessages(['code' => $e->getMessage()]);
        } catch (HubUnreachable) {
            throw ValidationException::withMessages(['website' => 'Can’t reach the website. Check the internet connection and the address, then try again.']);
        }
    }
}
