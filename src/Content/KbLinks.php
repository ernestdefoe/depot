<?php

namespace ErnestDefoe\Depot\Content;

use Carbon\Carbon;
use ErnestDefoe\Depot\Model\File;
use Flarum\Extension\ExtensionManager;
use Flarum\Http\UrlGenerator;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\ConnectionInterface;

/**
 * A file's documentation: the Knowledge Base article named after its
 * repository (ernestdefoe/depot → /kb/ext-depot), when that article is
 * published. Every published ext-* slug is read in one query and cached, so
 * linking a page, or a whole list of files, never costs a query per file.
 */
final class KbLinks
{
    public const CACHE_KEY = 'ernestdefoe-depot.kb-ext-slugs';

    /** Long enough to spare the database, short enough that a new article shows up soon. */
    private const TTL = 600;

    /** @var array<string, true>|null */
    private ?array $slugs = null;

    public function __construct(
        private ExtensionManager $extensions,
        private ConnectionInterface $db,
        private Repository $cache,
        private UrlGenerator $url,
    ) {
    }

    public function for(File $file): ?string
    {
        $repo = trim((string) $file->repo, '/');
        if ($repo === '') {
            return null;
        }

        $name = ($at = strrpos($repo, '/')) === false ? $repo : substr($repo, $at + 1);
        $slug = 'ext-'.strtolower($name);

        return isset($this->slugs()[$slug]) ? $this->url->to('forum')->route('kb.article', ['slug' => $slug]) : null;
    }

    /** @return array<string, true> */
    private function slugs(): array
    {
        // Without the Knowledge Base there is nothing to link, and its route does not exist.
        if (! $this->extensions->isEnabled('ernestdefoe-knowledge-base')) {
            return [];
        }

        return $this->slugs ??= $this->cache->remember(self::CACHE_KEY, self::TTL, fn () => array_fill_keys(
            $this->db->table('kb_articles')
                ->where('status', 'published')
                ->where('slug', 'like', 'ext-%')
                ->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', Carbon::now()))
                ->pluck('slug')->all(),
            true
        ));
    }
}
