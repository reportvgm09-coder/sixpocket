<?php

namespace App\Http\Controllers\Hub;

use App\Http\Controllers\Controller;
use App\Hub\HubException;
use App\Hub\PairHub;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PairController extends Controller
{
    public function store(Request $request, PairHub $pair): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:60'],
            'app_version' => ['required', 'string', 'max:20'],
        ]);

        try {
            ['hub' => $hub, 'token' => $token] = $pair->handle($data['code'], $data['name'], $data['app_version'], now());
        } catch (HubException $e) {
            return response()->json(['error' => 'refused', 'message' => $e->getMessage()], 422);
        }

        $club = $hub->club;

        return response()->json([
            'token' => $token,
            'club' => ['id' => $club->id, 'slug' => $club->slug, 'name' => $club->name],
        ], 201);
    }

    public function ping(): Response
    {
        return response()->noContent();
    }
}
