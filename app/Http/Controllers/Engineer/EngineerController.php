<?php

namespace App\Http\Controllers\Engineer;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class EngineerController extends Controller
{
    /** Engineer landing: New Report — the only engineer area built so far. */
    public function newReport(Request $request)
    {
        return view('engineer.new-report', ['forwardCount' => 0]);
    }

    public function master(Request $request)
    {
        return view('engineer.master');
    }
}
