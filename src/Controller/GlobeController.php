<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\View;
use Meridian\Domain\Globe;

final class GlobeController
{
    use Concerns;

    public function index(): void
    {
        require_cap('globe.view');
        View::render('globe', ['title' => t('nav.globe'), 'wide' => true]);
    }

    public function data(): void
    {
        require_cap('globe.view');
        View::json(Globe::payload($this->user()));
    }
}
