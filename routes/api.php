<?php

use App\Http\Controllers\Api\AccessRequestController;
use App\Http\Controllers\Api\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\Admin\ExclusionController as AdminExclusionController;
use App\Http\Controllers\Api\Admin\OnlineController as AdminOnlineController;
use App\Http\Controllers\Api\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\CurrentUserController;
use App\Http\Controllers\Api\DuplicateGroupCollectionController;
use App\Http\Controllers\Api\DuplicateWordGroupController;
use App\Http\Controllers\Api\FavoriteGroupCollectionController;
use App\Http\Controllers\Api\FavoriteWordGroupController;
use App\Http\Controllers\Api\GameAlertController;
use App\Http\Controllers\Api\GameController;
use App\Http\Controllers\Api\GameDrawingController;
use App\Http\Controllers\Api\GamePlayController;
use App\Http\Controllers\Api\GameRegistrationController;
use App\Http\Controllers\Api\GoogleAccountController;
use App\Http\Controllers\Api\GroupCollectionController;
use App\Http\Controllers\Api\GroupCollectionSharingController;
use App\Http\Controllers\Api\GroupCollectionWordGroupController;
use App\Http\Controllers\Api\ImpersonationController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PhoneLoginConfirmationController;
use App\Http\Controllers\Api\PreferencesController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\ShareInvitationController;
use App\Http\Controllers\Api\SiteVersionController;
use App\Http\Controllers\Api\UserProfileController;
use App\Http\Controllers\Api\WordController;
use App\Http\Controllers\Api\WordGroupCollectionTargetController;
use App\Http\Controllers\Api\WordGroupController;
use App\Http\Controllers\Api\WordGroupSharingController;
use App\Http\Controllers\Api\WordVoteController;
use App\Http\Middleware\AuthenticateIfVerified;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserIsNotSuspended;
use App\Http\Middleware\EnsureUserIsStaff;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', EnsureUserIsNotSuspended::class])->group(function () {
    // Reachable unverified: the SPA needs the user to redirect, and anyone may delete their account.
    Route::get('/user', [CurrentUserController::class, 'show'])->name('api.user');
    Route::delete('/user', [CurrentUserController::class, 'destroy'])->name('api.user.destroy');
    Route::post('/impersonate/leave', [ImpersonationController::class, 'destroy'])->name('impersonate.leave');

    Route::middleware('verified')->group(function () {
        Route::patch('user/preferences', [PreferencesController::class, 'update'])->name('api.user.preferences.update');
        Route::delete('user/google', [GoogleAccountController::class, 'destroy'])->name('api.user.google.destroy');

        // Logging a device in with this phone (see `PhoneLogin`): checking its code, then confirming it.
        Route::controller(PhoneLoginConfirmationController::class)->prefix('phone-login/{code}')->name('phone-login.')
            ->middleware('throttle:10,1')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::post('/', 'store')->name('confirm');
            });

        Route::put('word-groups/{word_group}/favorite', [FavoriteWordGroupController::class, 'update'])->name('word-groups.favorite.update');
        Route::delete('word-groups/{word_group}/favorite', [FavoriteWordGroupController::class, 'destroy'])->name('word-groups.favorite.destroy');
        Route::put('group-collections/{group_collection}/favorite', [FavoriteGroupCollectionController::class, 'update'])->name('group-collections.favorite.update');
        Route::delete('group-collections/{group_collection}/favorite', [FavoriteGroupCollectionController::class, 'destroy'])->name('group-collections.favorite.destroy');

        // The notifications of the app (bell of the header).
        Route::controller(NotificationController::class)->prefix('notifications')->name('notifications.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('unread-count', 'unreadCount')->name('unread-count');
            Route::post('read-all', 'markAllAsRead')->name('read-all');
            Route::post('{notification}/read', 'markAsRead')->name('read');
        });

        // Saved search alerts for upcoming games.
        Route::controller(GameAlertController::class)->prefix('game-alerts')->name('game-alerts.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::patch('{game_alert}', 'update')->name('update');
            Route::delete('{game_alert}', 'destroy')->name('destroy');
        });

        // Sharing, for the creator of a private group or collection; leaving, for its members.
        Route::controller(WordGroupSharingController::class)->prefix('word-groups/{word_group}')->name('word-groups.')->group(function () {
            Route::get('share-link', 'shareLink')->name('share-link.show');
            Route::post('share-link', 'regenerateShareLink')->name('share-link.regenerate');
            Route::get('access', 'access')->name('access.show');
            Route::patch('members/{user}', 'updateMember')->name('members.update');
            Route::delete('members/{user}', 'revoke')->name('members.destroy');
            Route::delete('membership', 'leave')->name('membership.destroy');
        });
        Route::controller(GroupCollectionSharingController::class)->prefix('group-collections/{group_collection}')->name('group-collections.')->group(function () {
            Route::get('share-link', 'shareLink')->name('share-link.show');
            Route::post('share-link', 'regenerateShareLink')->name('share-link.regenerate');
            Route::get('access', 'access')->name('access.show');
            Route::patch('members/{user}', 'updateMember')->name('members.update');
            Route::delete('members/{user}', 'revoke')->name('members.destroy');
            Route::delete('membership', 'leave')->name('membership.destroy');
        });

        // Share links, as opened by the people they were sent to.
        Route::controller(ShareInvitationController::class)->prefix('share')->name('share.')->group(function () {
            Route::get('word-groups/{word_group:share_token}', 'showWordGroup')->name('word-groups.show');
            Route::post('word-groups/{word_group:share_token}/access-request', 'requestWordGroup')->name('word-groups.access-request');
            Route::get('group-collections/{group_collection:share_token}', 'showGroupCollection')->name('group-collections.show');
            Route::post('group-collections/{group_collection:share_token}/access-request', 'requestGroupCollection')->name('group-collections.access-request');
        });

        // Decisions of creators on the access requests they received.
        Route::controller(AccessRequestController::class)->prefix('access-requests')->name('access-requests.')->group(function () {
            Route::post('word-groups/{word_group_access_request}/accept', 'acceptWordGroup')->name('word-groups.accept');
            Route::post('word-groups/{word_group_access_request}/refuse', 'refuseWordGroup')->name('word-groups.refuse');
            Route::post('group-collections/{group_collection_access_request}/accept', 'acceptGroupCollection')->name('group-collections.accept');
            Route::post('group-collections/{group_collection_access_request}/refuse', 'refuseGroupCollection')->name('group-collections.refuse');
        });

        // A user's page: their public identity and visible stats.
        Route::controller(UserProfileController::class)->prefix('users/{user}')->name('users.')->group(function () {
            Route::get('/', 'show')->name('show');
        });

        Route::post('word-groups/{word_group}/duplicate', DuplicateWordGroupController::class)->name('word-groups.duplicate');
        Route::post('group-collections/{group_collection}/duplicate', DuplicateGroupCollectionController::class)->name('group-collections.duplicate');

        Route::get('word-groups/{word_group}/collection-targets', WordGroupCollectionTargetController::class)->name('word-groups.collection-targets');
        Route::apiResource('word-groups', WordGroupController::class)->only(['store', 'update', 'destroy']);
        Route::patch('word-groups/{word_group}/words', [WordController::class, 'updateMany'])->name('word-groups.words.update-many');
        Route::delete('word-groups/{word_group}/words', [WordController::class, 'destroyMany'])->name('word-groups.words.destroy-many');
        Route::apiResource('word-groups.words', WordController::class)->shallow()->only(['store', 'update', 'destroy']);
        Route::put('words/{word}/vote', [WordVoteController::class, 'update'])->name('words.vote.update');
        Route::delete('words/{word}/vote', [WordVoteController::class, 'destroy'])->name('words.vote.destroy');
        Route::apiResource('group-collections', GroupCollectionController::class)->only(['store', 'update', 'destroy']);

        // Games prepared on groups, their share links, and the current user's registrations.
        Route::post('games', [GameController::class, 'store'])->name('games.store');
        Route::post('share/games/{token}', [GameController::class, 'openShareLink'])->name('share.games.open');
        Route::controller(GameController::class)->prefix('games/{game}')->name('games.')->group(function () {
            Route::put('/', 'update')->name('update');
            Route::put('visibility', 'updateVisibility')->name('visibility.update');
            Route::put('details', 'updateDetails')->name('details.update');
            Route::get('share-link', 'shareLink')->name('share-link');
            Route::post('share-link/regenerate', 'regenerateShareLink')->name('share-link.regenerate');
            Route::get('viewers', 'viewers')->name('viewers.index');
            Route::delete('viewers/{user}', 'revokeViewer')->name('viewers.destroy');
            Route::post('cancel', 'cancel')->name('cancel');
            Route::post('leave', 'transferAndLeave')->name('leave');
            Route::post('end', 'end')->name('end');
            Route::post('reschedule', 'reschedule')->name('reschedule');
            Route::delete('/', 'destroy')->name('destroy');
        });
        // The room of a game played on Gribouille, its play, and the drawings of its gallery.
        Route::controller(GamePlayController::class)->prefix('games/{game}/play')->name('games.play.')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/', 'open')->name('open');
            Route::post('start', 'start')->name('start');
            Route::post('end', 'end')->name('end');
            Route::post('pause', 'pause')->name('pause');
            Route::delete('pause', 'resume')->name('resume');
            Route::post('presence', 'markPresent')->name('presence');
            Route::delete('presence', 'markAbsent')->name('absence');
            Route::post('progress', 'progress')->name('progress');
            Route::post('spectating', 'watch')->name('spectating');
            Route::delete('spectating', 'stopWatching')->name('spectating.stop');
            Route::post('comments', 'comment')->middleware('throttle:60,1')->name('comments');
            Route::post('spectators/{user}/exclusion', 'excludeSpectator')->name('spectators.exclusion');
            Route::post('choice', 'choose')->name('choice');
            Route::post('messages', 'say')->middleware('throttle:60,1')->name('messages');
            Route::post('participants/{user}/exclusion', 'exclude')->name('exclusion');
            Route::delete('participants/{user}/exclusion', 'withdrawExclusionVote')->name('exclusion.withdraw');
            Route::post('turns/{turn}/report', 'report')->middleware('throttle:10,1')->name('report');
            Route::post('telephone/step', 'submitTelephoneStep')->name('telephone.step');
            Route::delete('telephone/step/ready', 'unreadyTelephoneStep')->name('telephone.step.unready');
            Route::post('telephone/reveal/next', 'advanceTelephoneReveal')->name('telephone.reveal.next');
            Route::post('telephone/reveal', 'jumpTelephoneReveal')->name('telephone.reveal.jump');
            Route::post('telephone/next-round', 'startNextTelephoneRound')->name('telephone.next-round');
            Route::post('telephone/steps/{step}/report', 'reportTelephoneStep')->middleware('throttle:10,1')->name('telephone.steps.report');
            Route::post('telephone/steps/{step}/vote', 'voteTelephoneStep')->middleware('throttle:30,1')->name('telephone.steps.vote');
            Route::post('impostor/stroke', 'submitImpostorStroke')->name('impostor.stroke');
            Route::post('impostor/vote', 'voteImpostor')->name('impostor.vote');
            Route::post('impostor/guess', 'submitImpostorGuess')->name('impostor.guess');
            Route::post('impostor/guess-vote', 'voteImpostorGuess')->name('impostor.guess-vote');
            Route::post('impostor/next-round', 'startNextImpostorRound')->name('impostor.next-round');
            Route::post('impostor/rounds/{round}/report', 'reportImpostorRound')->middleware('throttle:10,1')->name('impostor.rounds.report');
            Route::post('intercept/team', 'chooseInterceptTeam')->name('intercept.team');
            Route::post('intercept/teams/randomize', 'randomizeInterceptTeams')->name('intercept.teams.randomize');
            Route::post('intercept/word', 'voteInterceptWord')->name('intercept.word');
            Route::post('intercept/clues', 'addInterceptClue')->name('intercept.clues.store');
            Route::put('intercept/clues/order', 'reorderInterceptClues')->name('intercept.clues.order');
            Route::delete('intercept/clues/{clue}', 'deleteInterceptClue')->name('intercept.clues.destroy');
            Route::post('intercept/clues/{clue}/vote', 'toggleInterceptClueVote')->name('intercept.clues.vote');
            Route::post('intercept/ready', 'toggleInterceptReady')->name('intercept.ready');
            Route::post('intercept/matches', 'proposeInterceptMatch')->name('intercept.matches.store');
            Route::post('intercept/matches/{proposal}/vote', 'voteInterceptMatch')->name('intercept.matches.vote');
            Route::post('intercept/guesses', 'submitInterceptGuess')->name('intercept.guesses.store');
            Route::post('intercept/guesses/{guess}/vote', 'voteInterceptGuess')->name('intercept.guesses.vote');
            Route::post('intercept/guesses/{guess}/validate', 'validateInterceptGuess')->name('intercept.guesses.validate');
            Route::post('intercept/messages', 'sendInterceptMessage')->middleware('throttle:60,1')->name('intercept.messages');
            Route::post('intercept/next-round', 'startNextInterceptRound')->name('intercept.next-round');
            Route::post('mimic/clue', 'submitMimicClue')->name('mimic.clue');
            Route::post('mimic/vote', 'voteMimic')->name('mimic.vote');
            Route::post('mimic/guess', 'submitMimicGuess')->name('mimic.guess');
            Route::post('mimic/next-round', 'startNextMimicRound')->name('mimic.next-round');
            Route::post('spygrid/clue', 'submitSpygridClue')->name('spygrid.clue');
            Route::post('spygrid/guess', 'guessSpygridCard')->name('spygrid.guess');
            Route::post('spygrid/end-turn', 'endSpygridTurn')->name('spygrid.end-turn');
            Route::post('spygrid/next-round', 'startNextSpygridRound')->name('spygrid.next-round');
        });
        Route::put('games/{game}/play/turns/{turn}/drawing', [GameDrawingController::class, 'store'])->name('games.play.drawing.store');
        Route::put('games/{game}/play/impostor/rounds/{round}/drawing', [GameDrawingController::class, 'storeImpostorRound'])->name('games.play.impostor.drawing.store');
        Route::controller(GameRegistrationController::class)->prefix('games/{game}/registration')->name('games.registration.')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::patch('/', 'update')->name('update');
            Route::delete('/', 'destroy')->name('destroy');
        });

        Route::post('group-collections/{group_collection}/word-groups', [GroupCollectionWordGroupController::class, 'store'])
            ->name('group-collections.word-groups.store');
        Route::delete('group-collections/{group_collection}/word-groups', [GroupCollectionWordGroupController::class, 'destroy'])
            ->name('group-collections.word-groups.destroy');

        Route::prefix('admin')->name('admin.')->middleware(EnsureUserIsStaff::class)->group(function () {
            Route::get('stats', AdminDashboardController::class)->name('stats');

            Route::get('users', [AdminUserController::class, 'index'])->name('users.index');
            Route::get('users/{user}', [AdminUserController::class, 'show'])->name('users.show');
            Route::patch('users/{user}/name', [AdminUserController::class, 'updateName'])->name('users.name.update');
            Route::post('users/{user}/suspend', [AdminUserController::class, 'suspend'])->name('users.suspend');
            Route::delete('users/{user}/suspend', [AdminUserController::class, 'unsuspend'])->name('users.unsuspend');

            Route::middleware(EnsureUserIsAdmin::class)->group(function () {
                Route::patch('users/{user}/role', [AdminUserController::class, 'updateRole'])->name('users.role.update');
                Route::post('users/{user}/impersonate', [ImpersonationController::class, 'store'])->name('users.impersonate');
                Route::delete('users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');
            });

            Route::get('reports', [AdminReportController::class, 'index'])->name('reports.index');
            Route::get('reports/{report}/drawing', [AdminReportController::class, 'drawing'])->name('reports.drawing');
            Route::post('reports/{report}/review', [AdminReportController::class, 'review'])->name('reports.review');
            Route::delete('reports/{report}', [AdminReportController::class, 'destroy'])->name('reports.destroy');

            Route::get('exclusions', [AdminExclusionController::class, 'index'])->name('exclusions.index');
            Route::get('online', [AdminOnlineController::class, 'index'])->name('online.index');
        });
    });
});

/*
 * Public reading, open to guests: the versions of the site with their number of lists, searching, showing and exporting
 * public groups and collections, and their games. A verified
 * user is authenticated and sees what they can see; guests and unverified users only see public items.
 * Declared after the authenticated routes, so that a fixed path of theirs under `word-groups/` is not taken for a group id.
 */
Route::middleware([AuthenticateIfVerified::class, 'throttle:public-api'])->group(function () {
    Route::get('site-versions', SiteVersionController::class)->name('site-versions.index');
    Route::get('search/word-groups', [SearchController::class, 'wordGroups'])->name('search.word-groups');
    Route::get('search/group-collections', [SearchController::class, 'groupCollections'])->name('search.group-collections');
    Route::get('word-groups', [WordGroupController::class, 'index'])->name('word-groups.index');
    Route::get('word-groups/{word_group}', [WordGroupController::class, 'show'])->name('word-groups.show');
    Route::get('word-groups/{word_group}/words', [WordController::class, 'index'])->name('word-groups.words.index');
    Route::get('group-collections/{group_collection}', [GroupCollectionController::class, 'show'])->name('group-collections.show');

    // Games: those of the Explorer, of a group or collection, or of the current user; a game and its calendar event.
    Route::get('games', [GameController::class, 'index'])->name('games.index');
    Route::get('games/{game}', [GameController::class, 'show'])->name('games.show');
});

/*
 * The drawings of a game's turns, open to guests once the play of a public game is over. Apart from the public reading
 * above, as a gallery loads one image per turn: only guests are limited.
 */
Route::middleware([AuthenticateIfVerified::class, 'throttle:game-results'])->group(function () {
    Route::get('games/{game}/play/turns/{turn}/drawing', [GameDrawingController::class, 'show'])->name('games.play.drawing.show');
    Route::get('games/{game}/play/telephone/steps/{step}/drawing', [GameDrawingController::class, 'showTelephoneStep'])->name('games.play.telephone.drawing.show');
    Route::get('games/{game}/play/impostor/rounds/{round}/drawing', [GameDrawingController::class, 'showImpostorRound'])->name('games.play.impostor.drawing.show');
});
