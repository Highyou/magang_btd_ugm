<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

class RoleDashboard extends Page
{
    protected string $view = 'filament.pages.role-dashboard';

    public function getTitle(): string
    {
        return match (auth()->user()?->getRoleNames()->first()) {
            'pengaju' => 'Dashboard Pengaju',
            'approver' => 'Dashboard Approver',
            'operator' => 'Dashboard Operator',
            'admin' => 'Dashboard Admin',
            default => 'Dashboard',
        };
    }
}
