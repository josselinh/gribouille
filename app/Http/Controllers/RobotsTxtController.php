<?php

namespace App\Http\Controllers;

use App\Http\Pages\IndexedLocales;
use Illuminate\Http\Response;

/**
 * The robots.txt file, generated to give the sitemap's absolute address. It keeps crawlers out of the pages
 * reserved to logged-in users, but not out of `/api`: search engines render the SPA, which needs the public
 * endpoints to show a group or a collection. The pages are kept out in every language (`/fr/user/`).
 */
class RobotsTxtController extends Controller
{
    /**
     * @var list<string>
     */
    private const array DISALLOWED_PATHS = [
        '/user/',
        '/users/',
        '/share/',
        '/groups/new',
        '/groups/*/edit',
        '/collections/new',
        '/collections/*/edit',
        '/games/new',
        '/games/*/edit',
        '/games/*/play',
        '/games/*/watch',
        '/games/*/tv',
        '/link',
        '/email/',
        '/reset-password/',
    ];

    public function __invoke(): Response
    {
        $lines = [
            'User-agent: *',
            ...array_map(fn (string $path): string => "Disallow: {$path}", $this->disallowedPaths()),
            '',
            'Sitemap: '.url('/sitemap.xml'),
        ];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * The disallowed paths, at their plain address then under each language prefix.
     *
     * @return list<string>
     */
    private function disallowedPaths(): array
    {
        $paths = self::DISALLOWED_PATHS;
        foreach (IndexedLocales::prefixed() as $locale) {
            foreach (self::DISALLOWED_PATHS as $path) {
                $paths[] = "/{$locale->value}{$path}";
            }
        }

        return $paths;
    }
}
