<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\View;

final class NewsController
{
    use Concerns;

    public function index(): void
    {
        $u = $this->user();
        $all = can('news.publish');
        View::render('news', [
            'title' => t('nav.news'),
            'items' => Db::all('SELECT n.*, l.name AS location FROM hr_news n LEFT JOIN hr_locations l ON l.id = n.location_id
                                 WHERE n.company_id = ? AND (? = 1 OR n.location_id IS NULL OR n.location_id = ?) ORDER BY n.published_at DESC LIMIT 50',
                [$u['company_id'], $all ? 1 : 0, $u['location_id'] ?? 0]),
            'locations' => $all ? Db::all('SELECT id, name FROM hr_locations WHERE company_id = ? ORDER BY name', [$u['company_id']]) : [],
        ]);
    }

    public function store(): void
    {
        require_cap('news.publish');
        $u = $this->user();
        if (input('title') === '' || input('body') === '') {
            flash(t('news.invalid'), 'error');
            redirect('/news');
        }
        $loc = (int)input('location_id') ?: null;
        if ($loc && (int)Db::value('SELECT company_id FROM hr_locations WHERE id = ?', [$loc]) !== (int)$u['company_id']) {
            $loc = null;
        }
        $id = Db::insert('hr_news', ['company_id' => $u['company_id'], 'title' => mb_substr(input('title'), 0, 190), 'body' => mb_substr(input('body'), 0, 5000),
            'location_id' => $loc, 'author_id' => $u['id'], 'published_at' => now()]);
        Audit::log('news.published', 'news', $id);
        flash(t('news.published'));
        redirect('/news');
    }
}
