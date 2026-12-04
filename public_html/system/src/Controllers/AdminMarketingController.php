<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;
use App\Core\View;
use App\Services\AI;
use App\Services\Catalog;
use App\Services\CompaniesHouse;

/** Our own marketing: run any social agent for our brand, and Scout for prospecting. */
final class AdminMarketingController
{
    public const PROSPECT_STATUSES = ['new' => 'New', 'drafted' => 'Draft ready', 'contacted' => 'Contacted', 'replied' => 'Replied', 'skipped' => 'Skipped'];

    private function render(string $view, array $data): void
    {
        echo View::render($view, $data + ['user' => Auth::user()], 'layouts/admin');
    }

    public function index(): void
    {
        Auth::require();
        $social = array_filter(Catalog::agents(false), fn($a) => in_array($a['kind'], Catalog::SELF_SERVE, true));
        $this->render('admin/marketing/index', [
            'title' => 'Our marketing',
            'social' => $social,
            'chOk' => CompaniesHouse::configured(),
            'aiOk' => AI::configured(),
        ]);
    }
}
