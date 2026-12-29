<?php

namespace App\Support;

use App\Models\User;

/**
 * Role catalogue and navigation. One place owns the label and the sidebar
 * so the Users page and the shell cannot disagree.
 *
 * Shape: [ ['label' => group, 'items' => [ ...items ] ], ... ]
 * item: label, route, icon, optional params (placeholder area), optional
 *       match (route pattern for the active state), optional soon (not built),
 *       optional sub => [ ['label' => ..., 'route' => ..., 'fragment' => ...] ]
 *
 * A sub-menu entry is a route plus an optional #fragment — the sections inside
 * a page are anchors today and real routes later, and the sidebar does not care
 * which. Sub menus open with the rail, exactly as in the mockup.
 */
class Roles
{
    public static function navFor(?User $user): array
    {
        if (! $user) return [];

        return match ($user->role) {
            'admin' => [
                ['label' => 'Work', 'items' => [
                    ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'icon' => 'dashboard', 'soon' => true],
                    ['label' => 'Users', 'route' => 'admin.users.index', 'icon' => 'users', 'match' => 'admin.users.*'],
                    ['label' => 'Reports', 'route' => 'placeholder', 'params' => ['reports'], 'icon' => 'reports', 'soon' => true, 'sub' => [
                        ['label' => 'All reports', 'route' => 'placeholder', 'params' => ['reports']],
                        ['label' => 'Awaiting me', 'route' => 'placeholder', 'params' => ['reports']],
                        ['label' => 'Drafts', 'route' => 'placeholder', 'params' => ['reports']],
                    ]],
                    ['label' => 'Tasks', 'route' => 'placeholder', 'params' => ['tasks'], 'icon' => 'tasks', 'soon' => true, 'sub' => [
                        ['label' => 'Approvals', 'route' => 'placeholder', 'params' => ['tasks']],
                        ['label' => 'Next visit', 'route' => 'placeholder', 'params' => ['tasks']],
                        ['label' => 'Calendar', 'route' => 'placeholder', 'params' => ['tasks']],
                    ]],
                ]],
                ['label' => 'Data', 'items' => [
                    ['label' => 'Master data', 'route' => 'engineer.master', 'icon' => 'database', 'sub' => [
                        ['label' => 'Customers', 'route' => 'engineer.master', 'query' => ['tab' => 'customers']],
                        ['label' => 'Plants', 'route' => 'engineer.master', 'query' => ['tab' => 'plants']],
                        ['label' => 'Water systems', 'route' => 'engineer.master', 'query' => ['tab' => 'systems']],
                        ['label' => 'Chemicals', 'route' => 'engineer.master', 'query' => ['tab' => 'chemicals']],
                    ]],
                    ['label' => 'Historical data', 'route' => 'placeholder', 'params' => ['historical-data'], 'icon' => 'history', 'soon' => true],
                ]],
                ['label' => 'Account', 'items' => [
                    ['label' => 'Settings', 'route' => 'placeholder', 'params' => ['settings'], 'icon' => 'settings', 'soon' => true],
                ]],
            ],
            'engineer' => [
                ['label' => 'Work', 'items' => [
                    ['label' => 'Dashboard', 'route' => 'placeholder', 'params' => ['dashboard'], 'icon' => 'dashboard', 'soon' => true],
                    ['label' => 'New report', 'route' => 'engineer.new-report', 'icon' => 'report', 'sub' => [
                        ['label' => 'Create my own', 'route' => 'engineer.new-report'],
                        ['label' => 'Copy technician', 'route' => 'engineer.new-report', 'fragment' => 'copy'],
                    ]],
                    ['label' => 'Reports', 'route' => 'placeholder', 'params' => ['reports'], 'icon' => 'reports', 'soon' => true, 'sub' => [
                        ['label' => 'All reports', 'route' => 'placeholder', 'params' => ['reports']],
                        ['label' => 'Awaiting me', 'route' => 'placeholder', 'params' => ['reports']],
                        ['label' => 'My drafts', 'route' => 'placeholder', 'params' => ['reports']],
                        ['label' => 'Rejected', 'route' => 'placeholder', 'params' => ['reports']],
                    ]],
                    ['label' => 'Tasks', 'route' => 'placeholder', 'params' => ['tasks'], 'icon' => 'tasks', 'soon' => true, 'sub' => [
                        ['label' => 'Approvals', 'route' => 'placeholder', 'params' => ['tasks']],
                        ['label' => 'Next visit', 'route' => 'placeholder', 'params' => ['tasks']],
                        ['label' => 'Calendar', 'route' => 'placeholder', 'params' => ['tasks']],
                    ]],
                ]],
                ['label' => 'Data', 'items' => [
                    ['label' => 'Master data', 'route' => 'engineer.master', 'icon' => 'database', 'sub' => [
                        ['label' => 'Customers', 'route' => 'engineer.master', 'query' => ['tab' => 'customers']],
                        ['label' => 'Plants', 'route' => 'engineer.master', 'query' => ['tab' => 'plants']],
                        ['label' => 'Water systems', 'route' => 'engineer.master', 'query' => ['tab' => 'systems']],
                        ['label' => 'Chemicals', 'route' => 'engineer.master', 'query' => ['tab' => 'chemicals']],
                    ]],
                    ['label' => 'Historical data', 'route' => 'placeholder', 'params' => ['historical-data'], 'icon' => 'history', 'soon' => true],
                ]],
                ['label' => 'Account', 'items' => [
                    ['label' => 'Settings', 'route' => 'placeholder', 'params' => ['settings'], 'icon' => 'settings', 'soon' => true],
                ]],
            ],
            default => [
                ['label' => 'Work', 'items' => [
                    ['label' => 'Dashboard', 'route' => 'placeholder', 'params' => ['dashboard'], 'icon' => 'dashboard', 'soon' => true],
                ]],
            ],
        };
    }

    /** Route params are a positional list; turn them into a usable URL. */
    public static function url(array $entry): string
    {
        $url = isset($entry['params']) ? route($entry['route'], $entry['params']) : route($entry['route']);

        if (! empty($entry['query'])) {
            $url .= '?' . http_build_query($entry['query']);
        }

        if (! empty($entry['fragment'])) {
            $url .= '#' . $entry['fragment'];
        }

        return $url;
    }

    /** Is this nav item the current page? */
    public static function isActive(array $item): bool
    {
        if (! empty($item['match'])) {
            return request()->routeIs($item['match']);
        }

        if (! request()->routeIs($item['route'])) {
            return false;
        }

        if (! isset($item['params'])) {
            return true;
        }

        return request()->route('area') === $item['params'][0];
    }
}
