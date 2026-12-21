<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Public entry point of the API: tells clients which API and version they reached.
 */
final class ApiIndexController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['data' => [
            'name' => config('app.name').' API',
            'version' => 'v1',
        ]]);
    }
}
