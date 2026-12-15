<?php

namespace App\Http\Controllers;

use App\Enums\InterfaceLocale;
use App\Enums\Locale;
use App\Http\Pages\IndexedLocales;
use App\Http\Pages\PageMeta;
use App\Models\Game;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;

/**
 * Serves the HTML shell of the SPA, with the meta tags of each page: the public pages (home, Explorer, public
 * groups and collections) can be indexed, every other page is `noindex`. A path the SPA does not know, or a
 * group or collection the user cannot see, answers 404 with the same shell (the SPA shows its "not found" page); one
 * asked in another version of the site than that of its language is redirected there.
 * The version of the site given by the address's prefix (`/fr/explore`, see `IndexedLocales`) sets the language of the
 * texts and is kept by the canonical address.
 */
class PageController extends Controller
{
    /**
     * How many words or groups the description of a group or collection names.
     */
    private const int DESCRIPTION_ITEMS = 8;

    /**
     * Filters of the Explorer showing what belongs to the user (their items, favorites, the items shared with them),
     * which search engines must not index; `show`, `favorites`, `groups_owner`, `collections_owner` and
     * `games_involvement` for former links.
     *
     * @var list<string>
     */
    private const array PERSONAL_EXPLORER_FILTERS = ['show', 'favorites', 'owner', 'groups_owner', 'collections_owner', 'games_involvement'];

    public function home(Request $request): Response
    {
        return $this->render(new PageMeta(path: '/', indexable: true, interfaceLocale: $this->interfaceLocale($request)));
    }

    /**
     * The Explorer is indexed as a catalogue, without its filters; a search (`q`) or a personal filter (the user's own
     * items, favorites, items shared with them) is not.
     */
    public function explore(Request $request): Response
    {
        $interfaceLocale = $this->interfaceLocale($request);

        return $this->render(new PageMeta(
            title: __('seo.explore.title'),
            description: __('seo.explore.description'),
            path: '/explore',
            indexable: ! $request->filled('q') && ! $request->hasAny(self::PERSONAL_EXPLORER_FILTERS),
            interfaceLocale: $interfaceLocale,
        ));
    }

    /**
     * The free-draw page, indexed in every version of the site.
     */
    public function draw(Request $request): Response
    {
        $interfaceLocale = $this->interfaceLocale($request);

        return $this->render(new PageMeta(
            title: __('seo.draw.title'),
            description: __('seo.draw.description'),
            path: '/draw',
            indexable: true,
            interfaceLocale: $interfaceLocale,
        ));
    }

    /**
     * The privacy policy, indexed in every version of the site.
     */
    public function privacy(Request $request): Response
    {
        $interfaceLocale = $this->interfaceLocale($request);

        return $this->render(new PageMeta(
            title: __('seo.privacy.title'),
            description: __('seo.privacy.description'),
            path: '/privacy',
            indexable: true,
            interfaceLocale: $interfaceLocale,
        ));
    }

    /**
     * Named after the group and described by its best scored words, in the group's language. Only a public
     * group with words is indexed.
     */
    public function wordGroup(Request $request, string $wordGroupId): Response|RedirectResponse
    {
        $interfaceLocale = $this->interfaceLocale($request);
        $wordGroup = Str::isUuid($wordGroupId) ? WordGroup::query()->withCount('words')->find($wordGroupId) : null;
        if ($wordGroup === null || ! $wordGroup->isVisibleTo($this->viewer($request))) {
            return $this->notFound();
        }
        if (! $this->isInVersion($wordGroup->language, $interfaceLocale)) {
            return $this->redirectToVersionOf($request, $wordGroup->language);
        }

        $locale = $wordGroup->language->value;
        $description = null;
        if ($wordGroup->words_count > 0) {
            $names = $wordGroup->words()->orderByBestScore()
                ->limit(self::DESCRIPTION_ITEMS)->pluck('name');
            $description = trans_choice('seo.word_group.description', $wordGroup->words_count, [
                'words' => $this->enumerate($names->all(), $wordGroup->words_count),
            ], $locale);
        }

        return $this->render(new PageMeta(
            title: $wordGroup->name,
            description: $description,
            path: "/groups/{$wordGroup->getKey()}",
            indexable: ! $wordGroup->isPrivate() && $wordGroup->words_count > 0,
            locale: $locale,
            interfaceLocale: $interfaceLocale,
            inEveryVersion: false,
        ));
    }

    /**
     * Named after the collection and described by the groups the viewer can see (the public ones for search
     * engines), in the collection's language. Only a public collection showing groups is indexed.
     */
    public function groupCollection(Request $request, string $groupCollectionId): Response|RedirectResponse
    {
        $interfaceLocale = $this->interfaceLocale($request);
        $viewer = $this->viewer($request);
        $groupCollection = Str::isUuid($groupCollectionId) ? GroupCollection::query()->find($groupCollectionId) : null;
        if ($groupCollection === null || ! $groupCollection->isVisibleTo($viewer)) {
            return $this->notFound();
        }
        if (! $this->isInVersion($groupCollection->language, $interfaceLocale)) {
            return $this->redirectToVersionOf($request, $groupCollection->language);
        }

        $locale = $groupCollection->language->value;
        $visibleGroups = $groupCollection->wordGroups()->visibleTo($viewer);
        $groupsCount = (clone $visibleGroups)->count();
        $description = null;
        if ($groupsCount > 0) {
            $names = $visibleGroups->orderBy('word_groups.name')->limit(self::DESCRIPTION_ITEMS)->pluck('word_groups.name');
            $description = trans_choice('seo.group_collection.description', $groupsCount, [
                'groups' => $this->enumerate($names->all(), $groupsCount),
            ], $locale);
        }

        return $this->render(new PageMeta(
            title: $groupCollection->name,
            description: $description,
            path: "/collections/{$groupCollection->getKey()}",
            indexable: ! $groupCollection->isPrivate() && $groupsCount > 0,
            locale: $locale,
            interfaceLocale: $interfaceLocale,
            inEveryVersion: false,
        ));
    }

    /**
     * Named after its title and described by its date, for the previews of a shared link; never indexed,
     * as a game is soon over. Not found when the viewer cannot see it.
     */
    public function game(Request $request, string $gameId): Response|RedirectResponse
    {
        $interfaceLocale = $this->interfaceLocale($request);
        $game = Str::isUuid($gameId) ? Game::query()->find($gameId) : null;
        if ($game === null || ! $game->isVisibleTo($this->viewer($request))) {
            return $this->notFound();
        }
        if (! $this->isInVersion($game->language, $interfaceLocale)) {
            return $this->redirectToVersionOf($request, $game->language);
        }

        $name = $game->title;

        return $this->render(new PageMeta(
            title: __("seo.game.title.{$game->location->value}", ['name' => $name]),
            description: __("seo.game.description.{$game->location->value}", ['name' => $name, 'date' => $game->formattedStart()]),
        ));
    }

    /**
     * The pages of the application itself (account, authentication, creation…), never indexed.
     */
    public function application(Request $request): Response
    {
        $this->interfaceLocale($request);

        return $this->render(new PageMeta);
    }

    public function fallback(Request $request): Response
    {
        abort_if($request->is('api/*') || $request->expectsJson(), 404);
        $this->interfaceLocale($request);

        return $this->notFound();
    }

    /**
     * The language of the version of the site given by the address's prefix, which then sets the language of the texts;
     * otherwise the default one, the texts keeping the current language (the logged-in user's, see `SetLocale`).
     */
    private function interfaceLocale(Request $request): InterfaceLocale
    {
        $locale = IndexedLocales::fromPath($request->path());
        if ($locale !== IndexedLocales::default()) {
            App::setLocale($locale->value);
        }

        return $locale;
    }

    /**
     * Whether a group, a collection or a game is in the language of the version of the site asked: it only exists in
     * that of its language, any other redirecting there.
     */
    private function isInVersion(Locale $language, InterfaceLocale $version): bool
    {
        return $language->value === $version->value;
    }

    /**
     * Permanently redirects the page of a group, a collection or a game asked in another version of the site (an address
     * written by hand, a link from before the versions) to the same address in the version of its language, keeping the
     * query, as its language never changes.
     */
    private function redirectToVersionOf(Request $request, Locale $language): RedirectResponse
    {
        $url = IndexedLocales::urlIn(IndexedLocales::pathWithoutLocale($request->path()), $language);
        $query = $request->getQueryString();

        return redirect()->to($query === null ? $url : "{$url}?{$query}", 301);
    }

    private function notFound(): Response
    {
        return $this->render(new PageMeta, 404);
    }

    private function render(PageMeta $meta, int $status = 200): Response
    {
        return response()->view('app', ['meta' => $meta], $status);
    }

    /**
     * The user the public pages are shown to: a user whose email address is not verified is a guest, as for
     * the public API (`AuthenticateIfVerified`).
     */
    private function viewer(Request $request): ?User
    {
        $user = $request->user();

        return $user instanceof User && $user->hasVerifiedEmail() ? $user : null;
    }

    /**
     * "a, b, c", followed by an ellipsis when there are more than the names given.
     *
     * @param  list<string>  $names
     */
    private function enumerate(array $names, int $total): string
    {
        return implode(', ', $names).($total > count($names) ? '…' : '');
    }
}
