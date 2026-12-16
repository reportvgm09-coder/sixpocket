<?php

namespace App\Http\Controllers\Hub;

use App\Http\Controllers\Controller;
use App\Hub\HubState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Native\Desktop\Facades\App;
use Native\Desktop\Facades\Shell;

/**
 * What the counter window asks of the PC itself: open a link in the PC's
 * browser (the window never leaves the counter), and close the app.
 */
class DesktopController extends Controller
{
    private const HOSTS = ['wa.me', 'api.whatsapp.com', 'maps.google.com', 'www.google.com'];

    public function open(Request $request): Response|JsonResponse
    {
        $url = (string) $request->input('url');
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (($parts['scheme'] ?? null) !== 'https' || isset($parts['user']) || isset($parts['pass'])
            || ! in_array($host, [...self::HOSTS, $this->websiteHost()], true)) {
            return response()->json(['message' => 'The counter only opens WhatsApp, Maps and the club website.'], 422);
        }

        Shell::openExternal($url);

        return response()->noContent();
    }

    public function quit(): Response
    {
        App::quit();

        return response()->noContent();
    }

    private function websiteHost(): string
    {
        $website = HubState::load()->website ?? (string) config('sixpocket.hub.website');

        return strtolower((string) parse_url($website, PHP_URL_HOST));
    }
}
