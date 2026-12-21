<?php

namespace App\Http\Controllers;

abstract class Controller
{
    //

    /** Redirect ke return_to tervalidasi (mis. index dengan filter/pagination), atau ke fallback. */
    protected function returnTo(\Illuminate\Http\Request $request, string $fallback): string
    {
        return \App\Support\ReturnUrl::resolve($request, $fallback);
    }
}
