<?php

namespace App\Http\Controllers;

use App\Http\Pages\IndexedLocales;
use App\Models\GroupCollection;
use App\Models\WordGroup;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use XMLWriter;

/**
 * The sitemap for search engines: the home page, the Explorer, the privacy policy and the pages that can be indexed (see
 * `PageController`), public groups with words and public collections showing public groups, most recently
 * updated first. The home page, the Explorer and the privacy policy are listed in every version of the site (`IndexedLocales`), naming the
 * others; a group or a collection once, in the version of its language, the only one it exists in.
 */
class SitemapController extends Controller
{
    /**
     * The most URLs a sitemap may list.
     */
    public const int MAX_URLS = 50000;

    public function __invoke(): Response
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('urlset');
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $xml->writeAttribute('xmlns:xhtml', 'http://www.w3.org/1999/xhtml');

        $this->writePage($xml, '/');
        $this->writePage($xml, '/explore');
        $this->writePage($xml, '/privacy');
        $remaining = self::MAX_URLS - 3 * count(IndexedLocales::all());

        $wordGroups = WordGroup::query()->indexable()
            ->latest('updated_at')->limit($remaining)->get(['id', 'language', 'updated_at']);
        foreach ($wordGroups as $wordGroup) {
            $this->writeItemPage($xml, IndexedLocales::urlIn("/groups/{$wordGroup->getKey()}", $wordGroup->language), $wordGroup->updated_at);
        }
        $remaining -= $wordGroups->count();

        if ($remaining > 0) {
            $groupCollections = GroupCollection::query()->indexable()
                ->latest('updated_at')->limit($remaining)->get(['id', 'language', 'updated_at']);
            foreach ($groupCollections as $groupCollection) {
                $this->writeItemPage($xml, IndexedLocales::urlIn("/collections/{$groupCollection->getKey()}", $groupCollection->language), $groupCollection->updated_at);
            }
        }

        $xml->endElement();
        $xml->endDocument();

        return response($xml->outputMemory(), 200, ['Content-Type' => 'application/xml']);
    }

    /**
     * Lists the page of a group or a collection, which exists in a single version of the site.
     */
    private function writeItemPage(XMLWriter $xml, string $url, Carbon $lastModified): void
    {
        $xml->startElement('url');
        $xml->writeElement('loc', $url);
        $xml->writeElement('lastmod', $lastModified->toAtomString());
        $xml->endElement();
    }

    /**
     * Lists a page once per version of the site, each entry naming every version.
     */
    private function writePage(XMLWriter $xml, string $path): void
    {
        $alternates = IndexedLocales::alternates($path);
        foreach (IndexedLocales::all() as $locale) {
            $xml->startElement('url');
            $xml->writeElement('loc', IndexedLocales::url($path, $locale));
            foreach ($alternates as $hreflang => $alternateUrl) {
                $xml->startElement('xhtml:link');
                $xml->writeAttribute('rel', 'alternate');
                $xml->writeAttribute('hreflang', $hreflang);
                $xml->writeAttribute('href', $alternateUrl);
                $xml->endElement();
            }
            $xml->endElement();
        }
    }
}
