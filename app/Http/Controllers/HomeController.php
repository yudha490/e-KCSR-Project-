<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class HomeController extends Controller
{
    /** Fallback for anything that still points at "/" — e.g. a bookmarked
     *  root URL. Sign-in itself no longer comes through here. */
    public function __invoke(Request $request)
    {
        return redirect()->to($request->user()->homeUrl());
    }
}
