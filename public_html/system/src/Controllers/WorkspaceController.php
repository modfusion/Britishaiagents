<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Services\Catalog;

/** Opens the right workspace for an agent, based on the engine that powers it. */
final class WorkspaceController
{
    public function index(string $slug): void
    {
        $agent = Catalog::agent($slug, false) ?? throw new HttpException(404);
        match ($agent['kind']) {
            'social_media' => (new SocialController())->index($slug),
            'inbox' => (new InboxController())->index($slug),
            'assistant' => (new AssistantController())->index($slug),
            'lead_scout' => (new FinderController())->index($slug),
            'whatsapp', 'receptionist', 'call_centre' => (new CommsController())->index($slug),
            default => throw new HttpException(404),
        };
    }
}
