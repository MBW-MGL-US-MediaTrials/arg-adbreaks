<?php

namespace App\Http\Controllers;

use App\Support\BuildInfo;
use Illuminate\Http\JsonResponse;

/**
 * Reports which release a server is running. Available in every environment,
 * unlike the local-only portal, so production deployments can be checked.
 */
class VersionController extends Controller
{
    public function __invoke(BuildInfo $buildInfo): JsonResponse
    {
        $build = $buildInfo->read();

        return response()->json([
            'release' => $build['release'],
            'commit' => $build['commit'],
        ]);
    }
}
