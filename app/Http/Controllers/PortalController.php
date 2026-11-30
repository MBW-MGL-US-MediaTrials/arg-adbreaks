<?php

namespace App\Http\Controllers;

use App\Support\BuildInfo;
use Illuminate\Contracts\View\View;

class PortalController extends Controller
{
    public function __invoke(BuildInfo $buildInfo): View
    {
        if (! app()->isLocal()) {
            return view('landing');
        }

        return view('portal.index', $buildInfo->read());
    }
}
