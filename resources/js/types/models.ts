/** Colour theme of the interface: the system's one, or forced light or dark. */
export type Theme = 'system' | 'light' | 'dark';

/** Visual style of the interface, combined with the theme: Christmas by default, spring, summer, autumn, colourful (rounded font, vivid colours) or sober. */
export type Style = 'sober' | 'colorful' | 'christmas' | 'spring' | 'summer' | 'autumn';

/** A language of the content (the words of a group, the groups of a collection). */
export type Locale = 'en' | 'fr' | 'de';

/** A language of the interface (and of the emails), chosen independently of the content's: neither includes the other. */
export type InterfaceLocale = 'en' | 'fr' | 'de' | 'zh';

/** Kinds of emails the user chooses to receive or not (account emails are always sent). */
export type EmailNotification =
    | 'word_group_access_requested'
    | 'group_collection_access_requested'
    | 'access_request_decided'
    | 'share_type_changed'
    | 'word_group_favorited'
    | 'group_collection_favorited'
    | 'game_reminders'
    | 'game_alerts'
    | 'game_joining'
    | 'game_changes'
    | 'game_organizing';

/** The single reminder a player asks for before a game (`GameReminderTime`), none when null. */
export type GameReminderTime = 'day' | 'hour';

/** The current user's registration for a game. */
export interface GameRegistration {
    reminder: GameReminderTime | null;
}

/** Role of a user on the site. */
export type Role = 'user' | 'moderator' | 'admin';

/** The current user (GET /api/user). Other users are only exposed as `Pick<User, 'id' | 'name'>`. */
export interface User {
    id: string;
    /** Pseudo, shown to the other users. */
    name: string;
    email: string;
    role: Role;
    email_verified_at: string | null;
    /** False for a user who signed up with Google and has not set a password. */
    has_password: boolean;
    /** Whether a Google account is linked, to log in with it. */
    has_google: boolean;
    /** Profile picture of the linked Google account, shown to the user in the header. */
    avatar_url: string | null;
    theme: Theme;
    style: Style;
    /** Language of the interface and of the emails. */
    locale: InterfaceLocale;
    /** Whether each kind of email is sent to the user. */
    email_notifications: Record<EmailNotification, boolean>;
    created_at: string | null;
    /** Present while an administrator is impersonating this account. */
    impersonator: Pick<User, 'id' | 'name'> | null;
}

/** A user as returned by the administration users list (`GET /api/admin/users`). */
export interface AdminUser {
    id: string;
    name: string;
    email: string;
    role: Role;
    suspended_at: string | null;
    suspension_reason: string | null;
    email_verified_at: string | null;
    has_password: boolean;
    has_google: boolean;
    locale: InterfaceLocale;
    word_groups_count?: number;
    group_collections_count?: number;
    organized_games_count?: number;
    exclusions_count?: number;
    last_login_at: string | null;
    created_at: string | null;
}

/** Full administration view of a user (`GET /api/admin/users/{id}`). */
export interface AdminUserDetail {
    id: string;
    name: string;
    email: string;
    role: Role;
    suspended_at: string | null;
    suspension_reason: string | null;
    email_verified_at: string | null;
    has_password: boolean;
    has_google: boolean;
    locale: InterfaceLocale;
    last_login_at: string | null;
    created_at: string | null;
    counts: {
        word_groups: number;
        group_collections: number;
        organized_games: number;
        drawing_reports: number;
        exclusions: number;
    };
    recent_word_groups: {
        id: string;
        name: string;
        language: Locale;
        visibility: Visibility;
        created_at: string | null;
    }[];
    recent_group_collections: {
        id: string;
        name: string;
        language: Locale;
        visibility: Visibility;
        created_at: string | null;
    }[];
    recent_games: {
        id: string;
        title: string;
        visibility: Visibility;
        scheduled_at: string;
        status: string;
    }[];
    recent_reports: {
        id: string;
        word: string;
        reviewed_at: string | null;
        created_at: string | null;
    }[];
    recent_exclusions: {
        game_id: string;
        game_title: string;
        kind: 'player' | 'spectator';
        votes_count: number;
        excluded_at: string;
    }[];
}

/** A game room exclusion (`GET /api/admin/exclusions`). */
export interface AdminExclusion {
    user: {
        id: string;
        name: string;
        email: string;
        suspended_at: string | null;
    };
    game: {
        id: string;
        title: string;
    };
    kind: 'player' | 'spectator';
    votes_count: number;
    excluded_at: string;
}

/** An active session over the last 5 minutes (`GET /api/admin/online`). */
export interface AdminOnlineSession {
    id: string;
    user: {
        id: string;
        name: string;
        email: string;
        role: Role;
    } | null;
    ip_address: string | null;
    user_agent: string | null;
    last_activity: string;
}

/** A reported drawing (`GET /api/admin/reports`). */
export interface AdminReport {
    id: string;
    word: string;
    drawing_url: string;
    is_approved: boolean;
    has_turn: boolean;
    reviewed_at: string | null;
    created_at: string | null;
    game: { id: string; title: string } | null;
    drawer: { id: string; name: string; email: string; suspended_at: string | null } | null;
    reporter: { id: string; name: string } | null;
    reviewer: { id: string; name: string } | null;
}

/** Global statistics returned by `GET /api/admin/stats`. */
export interface AdminStats {
    online: {
        users: number;
        guests: number;
    };
    users: {
        total: number;
        verified: number;
        admins: number;
        moderators: number;
        last_30_days: number;
    };
    word_groups: {
        total: number;
        public: number;
    };
    group_collections: {
        total: number;
        public: number;
    };
    games: {
        total: number;
        upcoming: number;
        ongoing: number;
    };
    reports: {
        total: number;
        pending: number;
    };
    by_language: Record<
        Locale,
        {
            word_groups: number;
            group_collections: number;
            games: number;
        }
    >;
}

export type Visibility = 'public' | 'private';

export interface WordGroup {
    id: string;
    name: string;
    /** Language of its words. */
    language: Locale;
    visibility: Visibility;
    /** Whether the users who can see it can add words (and manage theirs). */
    accepts_contributions: boolean;
    /** While public and open: only its members (accepted through the share link) contribute. */
    contributions_members_only: boolean;
    /** Present in search results and on the detail endpoint. */
    creator?: Pick<User, 'id' | 'name'>;
    /** Only present in search results. */
    words_count?: number;
    /** Only when listed by a collection, for logged-in users: who added it to the collection (null once they were deleted). */
    added_by?: Pick<User, 'id' | 'name'> | null;
    /** Only when listed by a collection: when it was added to the collection (null for old additions). */
    added_at?: string | null;
    created_at: string | null;
    updated_at: string | null;
    /** Whether the current user favorited it; absent on some endpoints. */
    is_favorite?: boolean;
    /** Actions the current user may perform on the group. */
    can: {
        update: boolean;
        delete: boolean;
        share: boolean;
        manage_access: boolean;
        /** Whether the user is a member (accepted through the share link) who can give up their access. */
        leave: boolean;
        add_word: boolean;
        /** Whether the user changes and deletes every word, not only their own (creator, or member with a full sharing). */
        manage_contributions: boolean;
        duplicate: boolean;
        /** Only when listed through a collection: whether the user can remove it from that collection. */
        remove_from_collection?: boolean;
    };
}

export interface Word {
    id: string;
    name: string;
    /** Null once the author deleted their account; left out for visitors, who do not see the users' names. */
    creator?: Pick<User, 'id' | 'name'> | null;
    /**
     * Who renamed the word last: null when it was never renamed, renamed before this was recorded, or by an account since
     * deleted; left out for visitors.
     */
    updater?: Pick<User, 'id' | 'name'> | null;
    upvotes_count: number;
    downvotes_count: number;
    /** The current user's vote, null when they did not vote. */
    my_vote: WordVote | null;
    created_at: string | null;
    updated_at: string | null;
    /** Actions the current user may perform on the word. */
    can: {
        update: boolean;
        delete: boolean;
        /** Open group, visible to the user, and the word is not theirs. */
        vote: boolean;
    };
}

export type WordVote = 'up' | 'down';

/** Criterion by which a group page lists its words, sorted by the page itself (`listWords()` in `@/lib/wordList`). */
export type WordSort = 'name' | 'author' | 'created' | 'updated' | 'score';

export type SortDirection = 'asc' | 'desc';

export interface GroupCollection {
    id: string;
    name: string;
    /** Language of its groups, which are all in it. */
    language: Locale;
    visibility: Visibility;
    /** Whether the users who can see it can add groups (and remove the ones they added). */
    accepts_contributions: boolean;
    /** While public and open: only its members (accepted through the share link) contribute. */
    contributions_members_only: boolean;
    /** Present in search results and on the detail endpoint. */
    creator?: Pick<User, 'id' | 'name'>;
    /** Only present in search results. */
    word_groups_count?: number;
    /** Only present in search results: the words of the groups the user can see. */
    words_count?: number;
    created_at: string | null;
    updated_at: string | null;
    /** Whether the current user favorited it; absent on some endpoints. */
    is_favorite?: boolean;
    /** Only among the collections a group can be added to: whether it already contains that group. */
    contains_word_group?: boolean;
    /** Actions the current user may perform on the collection. */
    can: {
        update: boolean;
        delete: boolean;
        share: boolean;
        manage_access: boolean;
        /** Whether the user is a member (accepted through the share link) who can give up their access. */
        leave: boolean;
        add_word_group: boolean;
        /** Whether the user removes every group, not only those they added (creator, or member with a full sharing). */
        manage_contributions: boolean;
        duplicate: boolean;
    };
}

/** A collection as returned by its detail endpoint. */
export interface GroupCollectionDetail extends GroupCollection {
    /** Only the groups the current user can see. */
    word_groups: WordGroup[];
}

/**
 * Which groups or collections a search returns among those the user can see (`App\Enums\SearchScope`):
 * everything, other users', the user's own, their favorites or those shared with them.
 */
export type SearchScope = 'all' | 'others' | 'mine' | 'favorites' | 'shared';

/**
 * Order of search results after the name relevance: recently updated, most favorited, largest, alphabetical, and,
 * only in the list of the favorites or of the items shared with the user, the date of the favorite or of the sharing.
 */
export type SearchSort = 'recent' | 'popular' | 'largest' | 'name' | 'favorited' | 'shared';

export type FavoriteKind = 'word-groups' | 'group-collections';

/**
 * What a share link gives: `access` to a private item, `contribution` to a public item open to its
 * members only.
 */
export type AccessPurpose = 'access' | 'contribution';

/** An access (or contribution) request received by the creator of a group or collection. */
export interface AccessRequest {
    id: string;
    kind: FavoriteKind;
    purpose: AccessPurpose;
    item: { id: string; name: string };
    requester: Pick<User, 'id' | 'name'>;
    /** Set when the request was sent from a collection containing the group. */
    via_group_collection: { id: string; name: string } | null;
    created_at: string | null;
}

/** Kind of a notification of the app (`App\Enums\AppNotificationType`). */
export type AppNotificationType =
    | 'access_requested'
    | 'access_request_decided'
    | 'share_type_changed'
    | 'item_favorited'
    | 'game_registered'
    | 'game_room_opened'
    | 'game_cancelled'
    | 'game_deleted'
    | 'game_reminder'
    | 'game_overtime'
    | 'game_full'
    | 'game_results'
    | 'game_alert_matched'
    | 'game_organizer_transferred';

/**
 * A notification of the app (bell of the header), with the current names of its item and of the user who acted
 * (null once their account is deleted).
 */
export interface AppNotification {
    id: string;
    type: AppNotificationType;
    actor: Pick<User, 'id' | 'name'> | null;
    /**
     * Null when the notification must not name the item (a refused request sent from a collection). For a game, its
     * title, and no id once the game was deleted.
     */
    /** `language` gives the version of the site of the item's page; null for a deleted game. */
    item: { kind: FavoriteKind; id: string; name: string; language: Locale } | { kind: 'games'; id: string | null; name: string; language: Locale | null } | null;
    /** Access requests and their decisions. */
    purpose: AccessPurpose | null;
    /** Decisions only. */
    accepted: boolean | null;
    /** Changes of the type of sharing only. */
    share_type: ShareType | null;
    /** Notifications about a game: when it starts, in its organizer's time zone. */
    game: {
        scheduled_at: string;
        timezone: string;
        /** Reminders only. */
        reminder: 'day' | 'hour' | null;
        /** A cancelled game replaced by another one. */
        rescheduled_to_id: string | null;
    } | null;
    read_at: string | null;
    created_at: string | null;
}

/** What a user sees when opening a share link. */
export interface ShareInvitation {
    kind: FavoriteKind;
    /** Only when the user can see the item. */
    id?: string;
    name: string;
    /** Gives the version of the site of the item's page. */
    language: Locale;
    creator: { name: string };
    purpose: AccessPurpose;
    /** `accessible`: the user already has what the link gives. */
    status: 'accessible' | 'pending' | 'refused' | 'none';
}

/**
 * What the creator lets a member do (`App\Enums\ShareType`): only see the item, or, while it is open to
 * contributions, manage their own contributions only, or everyone's.
 */
export type ShareType = 'view' | 'partial' | 'full';

/** A member of a shared item, as listed to its creator. */
export interface ItemMember extends Pick<User, 'id' | 'name'> {
    share_type: ShareType;
    granted_at: string | null;
}

/** A user of the share list of a private game (players included), for its organizer. */
export interface GameViewer extends Pick<User, 'id' | 'name'> {
    granted_at: string | null;
}

/** Pending requests and members of a shared item, for its creator. */
export interface ItemAccess {
    pending_requests: AccessRequest[];
    members: ItemMember[];
}

/** Where a game stands (`App\Enums\GameStatus`). */
export type GameStatus = 'upcoming' | 'ongoing' | 'past' | 'cancelled';

/** The user's part in the games listed (`App\Enums\GameInvolvement`): every game, played without organizing it, or organized. */
export type GameInvolvement = 'all' | 'registered' | 'organized';

/** Part of the day a game starts in, on the viewer's clock (`App\Enums\GameTimeSlot`). */
export type GameTimeSlot = 'morning' | 'afternoon' | 'evening' | 'night';

/** Size of a game by its seats (`App\Enums\GameSize`): up to 6, 7 to 12, 13 and more. */
export type GameSize = 'small' | 'medium' | 'large';

/** Length of a game (`App\Enums\GameLength`): under an hour, an hour to an hour and a half, two hours and more. */
export type GameLength = 'short' | 'medium' | 'long';

/** Order of a list of games (`App\Enums\GameSort`). */
export type GameSort = 'date' | 'seats_left' | 'players';

/** Whether filtered games take each of the groups or one of them (`App\Enums\WordGroupsMatch`). */
export type WordGroupsMatch = 'all' | 'any';

/** Who draws in a game, used to filter games in "Find a game". */
export type GameDrawers = 'everyone' | 'organizer';

/** Word filtering settings of a game, chosen when it is planned. */
export interface GameWordSettings {
    /** Words scored at or below it are left out, when set. */
    score_threshold: number | null;
}

/** The game mode played in a Gribouille room (`App\Enums\GameMode`). */
export type GameMode = 'guessing' | 'telephone' | 'impostor' | 'intercept' | 'mimic' | 'spygrid';

export type GameTeam = 'a' | 'b';

export type GameInterceptClueRevealMode = 'all' | 'one_by_one';

export type GameInterceptRoundStatus = 'choosing_word' | 'writing_clues' | 'comparing_clues' | 'guessing' | 'round_summary' | 'ended';

export type GameInterceptGuessStatus = 'proposed' | 'validating' | 'accepted' | 'rejected';

export type GameInterceptChatScope = 'attacking_givers' | 'defending' | 'guessers';

/** The settings of the room of a game played on Gribouille, chosen with its rules. */
export interface GameRoomSettings {
    mode: GameMode;
    turn_seconds: number;
    /** How long the drawer has to pick their word. */
    choosing_seconds: number;
    word_choices: number;
    revealed_letters: number;
    /** The first letter of the word is always shown to the guessers. */
    shows_first_letter: boolean;
    /** The name of the word's group is shown to the guessers as a hint. */
    shows_word_group: boolean;
    /** Only the organizer draws (and scores no points); everyone else always guesses. */
    only_organizer_draws: boolean;
    /** Duration of a description step in Telephone mode. */
    description_seconds: number;
    /** Maximum steps per round in Telephone mode (null = one per player). */
    max_chain_steps: number | null;
    /** Drawing laps per round in Impostor mode. */
    impostor_laps: number;
    /** Voting duration in Impostor mode. */
    voting_seconds: number;
    /** Last-chance guess duration in Impostor mode. */
    guessing_seconds: number;
    /** Duration for other players to vote on the impostor's guess. */
    guess_vote_seconds: number;
    /** Number of full turns (A attacks then B attacks) in Intercept mode. */
    intercept_rounds: number;
    /** Number of clues selected per team in Intercept mode (2..5). */
    intercept_clues_count: number;
    /** Number of attempts allowed to guessers in Intercept mode. */
    intercept_max_guesses: number;
    /** Whether selected clues are revealed all at once or one by one. */
    intercept_clue_reveal_mode: GameInterceptClueRevealMode;
    /** Number of guessers per team in Intercept mode. */
    intercept_guessers_per_team: number;
    /** Optional word choice timer in seconds (null = unlimited). */
    intercept_choosing_seconds: number | null;
    /** Optional clue writing/voting timer in seconds (null = unlimited). */
    intercept_writing_seconds: number | null;
    /** Optional clue confrontation timer in seconds (null = unlimited). */
    intercept_comparing_seconds: number | null;
    /** Optional guessing timer in seconds (null = unlimited). */
    intercept_guessing_seconds: number | null;
    /** Number of words in the Mimic grid (9, 12, or 16). */
    mimic_grid_size: number;
    /** Number of clue laps per round in Mimic mode. */
    mimic_clue_laps: number;
    /** Optional clue timer per player in Mimic mode (null = unlimited). */
    mimic_clue_seconds: number | null;
    /** Optional voting timer in Mimic mode (null = unlimited). */
    mimic_voting_seconds: number | null;
    /** Optional mimic guess timer in Mimic mode (null = unlimited). */
    mimic_guessing_seconds: number | null;
    /** Board size in Spygrid mode (16 or 25). */
    spygrid_grid_size: number;
    /** Optional clue timer in Spygrid mode (null = unlimited). */
    spygrid_clue_seconds: number | null;
    /** Optional guessing timer in Spygrid mode (null = unlimited). */
    spygrid_guessing_seconds: number | null;
}

export interface Game {
    id: string;
    title: string;
    /** A private game is seen by its organizer, its players and the users who opened its share link. */
    visibility: Visibility;
    status: GameStatus;
    /** Its groups'. */
    language: Locale;
    word_settings: GameWordSettings;
    room: GameRoomSettings;
    scheduled_at: string;
    /** Its estimated end: the game is over once its organizer ends it, or some hours after it. */
    ends_at: string;
    /** When its organizer (or its room) ended it. */
    ended_at: string | null;
    duration_minutes: number;
    /** The organizer's time zone (IANA), in which the game is presented. */
    timezone: string;
    capacity: number;
    /** Seats taken, the organizer's included. */
    players_count: number;
    description: string | null;
    /** Detail only: the groups its words come from that the user can see, sorted by name, with their number of words. */
    word_groups?: WordGroup[];
    /** Left out for visitors. */
    organizer?: Pick<User, 'id' | 'name'>;
    /** Detail only, left out for visitors: in the order they registered. */
    players?: (Pick<User, 'id' | 'name'> & { avatar_url?: string | null })[];
    /** For logged-in users. */
    is_organizer?: boolean;
    /** Lists only, for logged-in users. */
    is_registered?: boolean;
    /** Detail only, for logged-in users: the user's reminders, null when they are not registered. */
    registration?: GameRegistration | null;
    /** When the room opens by itself. */
    room_opens_at: string;
    /** The game replacing this one, when rescheduled. */
    rescheduled_to_id: string | null;
    cancelled_at: string | null;
    created_at: string | null;
    /** Detail only: where its room stands, null until it opens, with its results once over and played. */
    play?: { status: GamePlayStatus; results: GameResults | null } | null;
    can: {
        register: boolean;
        update_registration: boolean;
        unregister: boolean;
        cancel: boolean;
        /** Its organizer leaves an upcoming game and passes organization to the first registered player. */
        transfer_and_leave: boolean;
        /** Its organizer ends it, once started. */
        end: boolean;
        /** The organizer edits a game still to be played, or reschedules it. */
        update: boolean;
        reschedule: boolean;
        /** The organizer changes its visibility, once over too, unless it is cancelled. */
        change_visibility: boolean;
        /** The organizer edits its title, description and visibility in any state, once over or cancelled too. */
        update_details: boolean;
        /** Its rules still change: until it starts or its room opens. */
        edit_rules: boolean;
        delete: boolean;
        /** The organizer of a private game gets its share link: not cancelled, nor full while to be played. */
        share: boolean;
        /** The organizer of a private game not cancelled manages its share list, the users who see it. */
        manage_viewers: boolean;
        /** A player enters the room of the game. */
        play: boolean;
        /** Whoever sees the game watches its room, a player too (on another screen). */
        watch: boolean;
        /** The organizer opens the room of the game while it is not open yet. */
        open_play: boolean;
        /** The organizer launches or ends the play of the open room. */
        manage_play: boolean;
    };
}

/** Where the play of a room stands (`App\Enums\GamePlayStatus`). */
export type GamePlayStatus = 'lobby' | 'playing' | 'ended';

export type GamePlayEndReason = 'organizer' | 'deserted' | 'time_limit';

export type GameTurnStatus = 'choosing' | 'drawing' | 'ended';

export type GameTurnEndReason = 'all_guessed' | 'time_up' | 'drawer_left' | 'reported' | 'play_ended';

/** What became of a message sent in the room (`App\Enums\GuessOutcome`). */
export type GuessOutcome = 'correct' | 'close' | 'sent' | 'withheld' | 'hidden';

export interface GameResultParticipant {
    id: string;
    name: string;
    avatar_url?: string | null;
    score: number;
    /** Order of arrival, which is the order of the turns. */
    turn_order: number;
    /** Team assignment in Intercept mode. */
    team?: GameTeam | null;
    is_organizer: boolean;
    /** Excluded from the room, by its organizer or a vote: still ranked, never back. */
    is_excluded: boolean;
}

export interface GamePlayParticipant extends GameResultParticipant {
    is_connected: boolean;
    /** Votes of the players connected to exclude them, out of how many would. */
    exclusion_votes: number;
    exclusion_votes_needed: number;
}

export interface GameTurn {
    id: string;
    number: number;
    status: GameTurnStatus;
    drawer_id: string | null;
    choosing_ends_at: string | null;
    started_at: string | null;
    ends_at: string | null;
    ended_at: string | null;
    end_reason: GameTurnEndReason | null;
    /** Given to the drawer and to the players who found it, and to everyone once the turn is over. */
    word: string | null;
    /** One entry per character of the word, a hidden letter being null; null while the drawer chooses. */
    hint: (string | null)[] | null;
    /** The name of the word's group, when the room shows it. */
    word_group_name: string | null;
    /** The players who found the word, in the order they did. */
    guesses: { user_id: string; points: number }[];
    drawer_points: number;
    /** Whether the current user reported its drawing (not broadcast). */
    reported_by_me?: boolean;
}

export interface GameChatMessage {
    id: string;
    user_id: string;
    /** Its author's name, as a spectator is not among the players. */
    user_name?: string;
    /** Written by a spectator: in the chat of everyone while the room waits or the play is paused, else for the spectators only. */
    is_spectator?: boolean;
    text: string;
    sent_at: string;
}

/** A spectator watching a room (read-only): never one of its players. */
export interface GamePlaySpectator {
    id: string;
    name: string;
}

export interface GameGalleryItem {
    id: string;
    number: number;
    word: string;
    drawer: (Pick<User, 'id' | 'name'> & { avatar_url?: string | null }) | null;
    has_drawing: boolean;
}

export interface GameResults {
    mode?: GameMode;
    participants: GameResultParticipant[];
    gallery: GameGalleryItem[];
    telephone_rounds?: GameTelephoneResultRound[];
    impostor_rounds?: GameImpostorResultRound[];
    intercept_rounds?: GameInterceptResultRound[];
    mimic_rounds?: GameMimicResultRound[];
    spygrid_rounds?: GameSpygridResultRound[];
    team_a_score?: number;
    team_b_score?: number;
}

export type GameSpygridRoundStatus = 'giving_clue' | 'guessing' | 'revealing' | 'ended';

export type GameSpygridCardKind = 'a' | 'b' | 'neutral' | 'assassin';

export type GameSpygridOutcome = 'team_a_found_all' | 'team_b_found_all' | 'team_a_hit_assassin' | 'team_b_hit_assassin';

export interface GameSpygridCard {
    index: number;
    word: string;
    kind: GameSpygridCardKind | null;
    revealed: boolean;
    revealed_by_team: GameTeam | null;
}

export interface GameSpygridClueEntry {
    team: GameTeam;
    word: string;
    count: number;
    spymaster_id: string | null;
}

export interface GameSpygridRound {
    id: string;
    number: number;
    status: GameSpygridRoundStatus;
    starting_team: GameTeam;
    current_team: GameTeam;
    team_a_spymaster_id: string | null;
    team_b_spymaster_id: string | null;
    cards: GameSpygridCard[];
    current_clue_word: string | null;
    current_clue_count: number | null;
    guesses_remaining: number | null;
    guesses_made_this_turn: number;
    clue_history: GameSpygridClueEntry[];
    winner_team: GameTeam | null;
    outcome: GameSpygridOutcome | null;
    phase_started_at: string | null;
    phase_ends_at: string | null;
}

export interface GameSpygridState {
    team_a_score: number;
    team_b_score: number;
    team_a_remaining: number;
    team_b_remaining: number;
    round: GameSpygridRound | null;
    my_role?: 'spymaster' | 'operative' | null;
    my_team?: GameTeam | null;
}

export interface GameSpygridResultRound {
    id: string;
    number: number;
    starting_team: GameTeam;
    winner_team: GameTeam | null;
    outcome: GameSpygridOutcome | null;
    cards: { word: string; kind: GameSpygridCardKind; revealed: boolean; revealed_by_team: GameTeam | null }[];
    clue_history: GameSpygridClueEntry[];
}

export type GameMimicRoundStatus = 'giving_clues' | 'voting' | 'guessing' | 'revealing' | 'ended';

export type GameMimicOutcome = 'insiders_won' | 'mimic_escaped' | 'mimic_guessed' | 'mimic_left';

export interface GameMimicClue {
    id: string;
    lap: number;
    turn_index: number;
    author_id: string | null;
    text: string;
}

export interface GameMimicRound {
    id: string;
    number: number;
    status: GameMimicRoundStatus;
    grid_words: { name: string; word_group_name: string | null }[];
    secret_word_index: number | null;
    secret_word: string | null;
    mimic_id: string | null;
    mimic_guess_index: number | null;
    player_ids: string[];
    total_laps: number;
    current_lap: number;
    current_turn_index: number;
    current_speaker_id: string | null;
    outcome: GameMimicOutcome | null;
    phase_started_at: string | null;
    phase_ends_at: string | null;
    clues: GameMimicClue[];
    votes_count: number;
    voted_user_ids: string[];
    votes: { voter_id: string; accused_id: string }[];
}

export interface GameMimicState {
    round: GameMimicRound | null;
    my_role?: 'mimic' | 'insider' | null;
    my_vote?: string | null;
}

export interface GameMimicResultRound {
    id: string;
    number: number;
    secret_word: string;
    secret_word_group_name: string | null;
    mimic: (Pick<User, 'id' | 'name'> & { avatar_url?: string | null }) | null;
    guessed_word: string | null;
    outcome: GameMimicOutcome | null;
    clues: {
        id: string;
        lap: number;
        author: (Pick<User, 'id' | 'name'> & { avatar_url?: string | null }) | null;
        text: string;
    }[];
}

export interface GameInterceptClue {
    id: string;
    author_id: string | null;
    text: string;
    is_selected: boolean;
    reveal_order: number | null;
    is_matched: boolean;
    votes_count: number;
    voter_ids: string[];
    voted_by_me: boolean;
    my_vote_weight?: number | null;
}

export interface GameInterceptMatchProposal {
    id: string;
    attacking_clue_id: string;
    defending_clue_id: string;
    proposer_id: string | null;
    is_accepted: boolean | null;
    accepts_count: number;
    rejects_count: number;
    my_vote: boolean | null;
}

export interface GameInterceptGuess {
    id: string;
    attempt_number: number;
    author_id: string | null;
    text: string;
    status: GameInterceptGuessStatus;
    votes_count: number;
    voted_by_me: boolean;
    accepts_count: number;
    rejects_count: number;
    my_validation: boolean | null;
}

export interface GameInterceptMessage {
    id: string;
    scope: GameInterceptChatScope;
    user_id: string | null;
    user_name: string;
    text: string;
    sent_at: string;
}

export interface GameInterceptRound {
    id: string;
    number: number;
    turn_number: number;
    attacking_team: GameTeam;
    status: GameInterceptRoundStatus;
    clue_giver_ids: string[];
    guesser_ids: string[];
    defender_ids: string[];
    ready_user_ids: string[];
    attacking_clues_locked: boolean;
    defending_clues_locked: boolean;
    revealed_clues_count: number;
    attempts_used: number;
    word: string | null;
    word_group_name: string | null;
    word_choices: { id: string; name: string; word_group_name: string | null }[];
    word_choice_votes: Record<string, string>;
    word_found: boolean;
    clean_sweep: boolean;
    attacking_points: number;
    defending_points: number;
    phase_started_at: string | null;
    phase_ends_at: string | null;
    attacking_clues: GameInterceptClue[];
    defending_clues: GameInterceptClue[];
    match_proposals: GameInterceptMatchProposal[];
    guesses: GameInterceptGuess[];
    has_word_tie: boolean;
    has_clue_tie: boolean;
    has_match_tie: boolean;
    has_guess_tie: boolean;
}

export interface GameInterceptState {
    team_a_score: number;
    team_b_score: number;
    total_rounds: number;
    round: GameInterceptRound | null;
    my_role?: 'clue_giver' | 'guesser' | 'defender' | null;
    my_team?: GameTeam | null;
    my_chat_scope?: GameInterceptChatScope | null;
    messages?: GameInterceptMessage[];
}

export interface GameInterceptResultRound {
    id: string;
    number: number;
    turn_number: number;
    attacking_team: GameTeam;
    word: string | null;
    word_group_name: string | null;
    word_found: boolean;
    clean_sweep: boolean;
    attacking_points: number;
    defending_points: number;
    attacking_clues: { id: string; text: string; is_matched: boolean; reveal_order: number | null }[];
    defending_clues: { id: string; text: string }[];
    guesses: { id: string; attempt_number: number; text: string; status: GameInterceptGuessStatus }[];
}

export type GameImpostorRoundStatus = 'drawing' | 'voting' | 'guessing' | 'revealing' | 'ended';

export type GameImpostorOutcome = 'artists_won' | 'impostor_escaped' | 'impostor_guessed' | 'impostor_left';

export interface GameImpostorPlayer {
    user_id: string;
    color: string;
}

export interface GameImpostorStroke {
    id: string;
    lap: number;
    turn_index: number;
    author_id: string | null;
    color: string;
    size: number;
    points: number[];
}

export interface GameImpostorVote {
    voter_id: string;
    accused_id: string;
}

export interface GameImpostorRound {
    id: string;
    number: number;
    status: GameImpostorRoundStatus;
    total_laps: number;
    current_lap: number;
    players: GameImpostorPlayer[];
    current_turn_index: number;
    current_drawer_id: string | null;
    phase_started_at: string | null;
    phase_ends_at: string | null;
    word: string | null;
    word_group_name: string | null;
    impostor_id: string | null;
    impostor_guess: string | null;
    impostor_guess_yes_count?: number;
    impostor_guess_no_count?: number;
    impostor_guess_voted_user_ids?: string[];
    outcome: GameImpostorOutcome | null;
    has_drawing: boolean;
    is_hidden: boolean;
    votes_count: number;
    voted_user_ids: string[];
    votes: GameImpostorVote[];
    strokes_count?: number;
    strokes: GameImpostorStroke[];
    reported_by_me?: boolean;
}

export interface GameImpostorState {
    round: GameImpostorRound | null;
    my_role?: 'impostor' | 'artist' | null;
    my_vote?: string | null;
    my_guess_vote?: boolean | null;
}

export interface GameImpostorResultRound {
    id: string;
    number: number;
    word: string;
    word_group_name: string | null;
    impostor: (Pick<User, 'id' | 'name'> & { avatar_url?: string | null }) | null;
    impostor_guess: string | null;
    outcome: GameImpostorOutcome | null;
    has_drawing: boolean;
    players?: {
        id: string;
        name: string;
        color: string;
        is_impostor: boolean;
    }[];
}

export type GameTelephoneRoundStatus = 'playing' | 'revealing' | 'ended';

export type GameTelephoneStepKind = 'draw' | 'describe';

export type GameTelephoneVoteValue = 'up' | 'down';

export type GameTelephonePrompt =
    | { kind: 'word'; text: string; word_group_name: string | null }
    | { kind: 'description'; text: string }
    | { kind: 'drawing'; drawing_step_id: string; reported_by_me?: boolean }
    | { kind: 'missing_drawing' };

export interface GameTelephoneMyStep {
    id: string;
    step_number: number;
    kind: GameTelephoneStepKind;
    description: string | null;
    has_drawing: boolean;
    is_ready: boolean;
    prompt: GameTelephonePrompt;
}

export interface GameTelephoneRevealedStep {
    id: string;
    step_number: number;
    kind: GameTelephoneStepKind;
    author_id: string | null;
    description: string | null;
    has_drawing: boolean;
    is_hidden: boolean;
    votes_up: number;
    votes_down: number;
    my_vote?: GameTelephoneVoteValue | null;
    reported_by_me?: boolean;
}

export interface GameTelephoneRevealedChain {
    id: string;
    position: number;
    owner_id: string | null;
    word: string;
    word_group_name: string | null;
    steps: GameTelephoneRevealedStep[];
}

export interface GameTelephoneRound {
    id: string;
    number: number;
    status: GameTelephoneRoundStatus;
    total_steps: number;
    current_step: number;
    step_kind: GameTelephoneStepKind;
    step_started_at: string | null;
    step_ends_at: string | null;
    ready_count: number;
    active_count: number;
    ready_user_ids: string[];
    previous_ready_user_ids?: string[];
    player_order: string[];
    chains_count: number;
    reveal_chain_index: number;
    reveal_step_number: number;
    reveal_advances_at: string | null;
    is_reveal_complete: boolean;
    active_vote_count: number;
    active_voter_ids: string[];
    eligible_voters_count: number;
}

export interface GameTelephoneState {
    round: GameTelephoneRound | null;
    my_step?: GameTelephoneMyStep | null;
    chains: GameTelephoneRevealedChain[];
}

export interface GameTelephoneResultStep {
    id: string;
    step_number: number;
    kind: GameTelephoneStepKind;
    author: (Pick<User, 'id' | 'name'> & { avatar_url?: string | null }) | null;
    description: string | null;
    has_drawing: boolean;
}

export interface GameTelephoneResultChain {
    id: string;
    position: number;
    owner: (Pick<User, 'id' | 'name'> & { avatar_url?: string | null }) | null;
    word: string;
    word_group_name: string | null;
    steps: GameTelephoneResultStep[];
}

export interface GameTelephoneResultRound {
    id: string;
    number: number;
    chains: GameTelephoneResultChain[];
}

/** The state of a room (`GamePlayResource`): as broadcast to everyone, or as the current user sees it (with the optional fields). */
export interface GamePlay {
    id: string;
    game_id: string;
    status: GamePlayStatus;
    mode: GameMode;
    capacity?: number;
    settings: GameRoomSettings;
    opened_at: string | null;
    started_at: string | null;
    ended_at: string | null;
    end_reason: GamePlayEndReason | null;
    /** When the organizer paused the play, its time standing still since; null while it goes on. */
    paused_at: string | null;
    /** When the timer was frozen via CLI without blocking play; null while it goes on. */
    frozen_at: string | null;
    participants: GamePlayParticipant[];
    /** Registered players of the game while the room is in the waiting room (connected or not yet there). */
    registered_players?: { id: string; name: string }[];
    /** The spectators watching the room, its players left out. */
    spectators: GamePlaySpectator[];
    /** The players the current user votes to exclude (not broadcast). */
    my_exclusion_votes?: string[];
    turn: GameTurn | null;
    /** Summary of the just-ended turn (for instant transitions with no pause). */
    previous_turn?: {
        id: string;
        drawer_id: string | null;
        end_reason: GameTurn['end_reason'];
        word: string | null;
        guesses: GameTurn['guesses'];
    } | null;
    /** Only to the drawer while they choose. */
    choices?: { id: string; name: string; word_group_name: string | null }[];
    /** Present in Telephone mode. */
    telephone?: GameTelephoneState;
    /** Present in Impostor mode. */
    impostor?: GameImpostorState;
    /** Present in Intercept mode. */
    intercept?: GameInterceptState;
    /** Present in Mimic mode. */
    mimic?: GameMimicState;
    /** Present in Spygrid mode. */
    spygrid?: GameSpygridState;
    /** The last messages of the chat, while the room is open. */
    messages?: GameChatMessage[];
    server_time: string;
}

/** A request to log a device in with a phone (`POST /login/phone`): its code, shown, and its secret, kept by the device. */
export interface PhoneLoginRequest {
    code: string;
    secret: string;
    expires_at: string;
}

/** Whether a request to log a device in with a phone was confirmed (`POST /login/phone/session`). */
export type PhoneLoginStatus = 'pending' | 'confirmed';

/** A request waiting for its confirmation on the phone (`GET /api/phone-login/{code}`). */
export interface PhoneLoginCode {
    code: string;
    expires_at: string;
}
