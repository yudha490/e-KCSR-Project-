<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class PlaceholderController extends Controller
{
    /**
     * "Under construction" page for every area that is not built yet.
     * Non-active roles (manager, technician, lab, finance) land here too.
     */
    public function __invoke(Request $request, string $area = 'dashboard')
    {
        $labels = [
            'dashboard' => 'Dashboard',
            'reports' => 'Reports',
            'tasks' => 'Tasks',
            'historical-data' => 'Historical Data',
            'settings' => 'Settings',
            'clients' => 'Clients',
            'plants' => 'Plants',
            'master-data' => 'Master Data',
        ];

        return view('placeholders.build', [
            'area' => $area,
            'title' => $labels[$area] ?? ucfirst(str_replace('-', ' ', $area)),
        ]);
    }
}
